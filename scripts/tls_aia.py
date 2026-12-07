"""Complète automatiquement une chaîne TLS incomplète via AIA (« CA Issuers »).

Certains serveurs (dont connexion.leaudiledefrance.fr) n'envoient que leur
certificat feuille, sans l'intermédiaire. Les navigateurs le récupèrent seuls
via l'extension AIA ; Python / OpenSSL non. Plutôt que de figer un
intermédiaire en dur (qui casse à chaque renouvellement côté serveur), on :

  1. tente une connexion avec certifi + les intermédiaires déjà en cache ;
  2. en cas d'échec de vérification, lit l'URL « CA Issuers » du certificat
     servi, télécharge l'intermédiaire (et ses parents si besoin), le met en
     cache, puis re-vérifie.

Sécurité : les intermédiaires téléchargés ne sont PAS des ancres de confiance.
VERIFY_X509_PARTIAL_CHAIN est explicitement désactivé, donc la chaîne doit
toujours remonter jusqu'à une racine de certifi — un intermédiaire forgé
serait rejeté.

Bibliothèque standard uniquement.
"""
from __future__ import annotations

import os
import socket
import ssl
import tempfile
import urllib.request
from pathlib import Path

import certifi

# OID 1.3.6.1.5.5.7.48.2 (id-ad-caIssuers), encodé DER
_CA_ISSUERS_OID = bytes.fromhex("06082b06010505073002")
_MAX_DEPTH = 4


def _ca_issuer_urls(der: bytes) -> list[str]:
    """Extrait les URL « CA Issuers » (AIA) d'un certificat DER."""
    urls = []
    pos = 0
    while True:
        i = der.find(_CA_ISSUERS_OID, pos)
        if i < 0:
            return urls
        j = i + len(_CA_ISSUERS_OID)
        # GeneralName uniformResourceIdentifier : tag [6] IMPLICIT IA5String = 0x86
        if j + 2 <= len(der) and der[j] == 0x86:
            length = der[j + 1]
            start = j + 2
            if length & 0x80:  # longueur sur plusieurs octets
                n = length & 0x7F
                length = int.from_bytes(der[start:start + n], "big")
                start += n
            url = der[start:start + length].decode("ascii", "replace")
            if url.lower().startswith(("http://", "https://")):
                urls.append(url)
        pos = j


def _tlv(buf: bytes, pos: int) -> tuple[int, int, int]:
    """Lit un TLV DER à `pos` : retourne (tag, début du contenu, fin)."""
    tag = buf[pos]
    length = buf[pos + 1]
    start = pos + 2
    if length & 0x80:
        n = length & 0x7F
        length = int.from_bytes(buf[start:start + n], "big")
        start += n
    return tag, start, start + length


def _is_self_signed(der: bytes) -> bool:
    """Vrai si issuer == subject (certificat racine)."""
    _, cert_start, _ = _tlv(der, 0)                 # Certificate
    _, tbs_start, tbs_end = _tlv(der, cert_start)   # TBSCertificate
    fields = []
    pos = tbs_start
    while pos < tbs_end:
        tag, start, end = _tlv(der, pos)
        fields.append((tag, der[pos:end]))
        pos = end
    if fields and fields[0][0] == 0xA0:  # [0] version, optionnel
        fields = fields[1:]
    # serial, signature, issuer, validity, subject
    return fields[2][1] == fields[4][1]


def _to_pem(data: bytes) -> str:
    if b"-----BEGIN CERTIFICATE-----" in data:
        return data.decode("ascii")
    return ssl.DER_cert_to_PEM_cert(data)


def _pem_to_der(pem: str) -> bytes:
    return ssl.PEM_cert_to_DER_cert(pem)


def _build_context(cache_file: Path) -> ssl.SSLContext:
    ctx = ssl.create_default_context(cafile=certifi.where())
    if cache_file.is_file() and cache_file.stat().st_size > 0:
        try:
            ctx.load_verify_locations(cafile=str(cache_file))
        except ssl.SSLError:
            pass  # cache corrompu : ignoré, il sera régénéré
    # La chaîne doit remonter à une racine certifi (cf. docstring).
    ctx.verify_flags &= ~getattr(ssl, "VERIFY_X509_PARTIAL_CHAIN", 0)
    return ctx


def _probe(ctx: ssl.SSLContext, host: str, port: int, timeout: float) -> None:
    with socket.create_connection((host, port), timeout=timeout) as sock:
        with ctx.wrap_socket(sock, server_hostname=host):
            pass


def _fetch_leaf(host: str, port: int, timeout: float) -> bytes:
    """Certificat feuille servi (sans vérification : il ne sert qu'à lire l'AIA)."""
    ctx = ssl.create_default_context()
    ctx.check_hostname = False
    ctx.verify_mode = ssl.CERT_NONE
    with socket.create_connection((host, port), timeout=timeout) as sock:
        with ctx.wrap_socket(sock, server_hostname=host) as tls:
            return tls.getpeercert(binary_form=True)


def _download(url: str, timeout: float) -> bytes:
    req = urllib.request.Request(url, headers={"User-Agent": "copro-tls-aia/1.0"})
    with urllib.request.urlopen(req, timeout=timeout) as resp:  # noqa: S310 - URL issue du certificat
        return resp.read(256 * 1024)


def _write_atomic(path: Path, content: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=path.parent, prefix=".aia-", suffix=".tmp")
    try:
        with os.fdopen(fd, "w") as fh:
            fh.write(content)
        os.chmod(tmp, 0o664)
        os.replace(tmp, path)
    except BaseException:
        try:
            os.unlink(tmp)
        except FileNotFoundError:
            pass
        raise


def ssl_context_for(host: str, cache_file: Path, port: int = 443, timeout: float = 15.0) -> ssl.SSLContext:
    """Retourne un SSLContext capable de vérifier `host`, en complétant la chaîne si besoin."""
    ctx = _build_context(cache_file)
    try:
        _probe(ctx, host, port, timeout)
        return ctx
    except ssl.SSLCertVerificationError as first_error:
        original = first_error

    # Remonte la chaîne via AIA
    pems: list[str] = []
    der = _fetch_leaf(host, port, timeout)
    seen: set[str] = set()
    for _ in range(_MAX_DEPTH):
        urls = [u for u in _ca_issuer_urls(der) if u not in seen]
        if not urls:
            break
        url = urls[0]
        seen.add(url)
        try:
            data = _download(url, timeout)
            pem = _to_pem(data)
            der = _pem_to_der(pem)
            self_signed = _is_self_signed(der)
        except (OSError, ValueError, IndexError):
            break
        if self_signed:
            # Racine : on ne l'ajoute JAMAIS (servie en HTTP, elle pourrait être
            # forgée) ; seules les racines de certifi font foi.
            break
        pems.append(pem)

    if not pems:
        raise ssl.SSLCertVerificationError(
            f"Chaîne TLS incomplète pour {host} et aucun intermédiaire récupérable via AIA ({original})"
        )

    # Conserve les anciens intermédiaires en plus des nouveaux (rotation progressive
    # côté serveur), sans doublon.
    try:
        existing = cache_file.read_text() if cache_file.is_file() else ""
    except OSError:
        existing = ""
    blocks = [b.strip() + "\n" for b in pems]
    for b in existing.split("-----END CERTIFICATE-----"):
        if "-----BEGIN CERTIFICATE-----" in b:
            blk = b.strip() + "\n-----END CERTIFICATE-----\n"
            if blk not in blocks:
                blocks.append(blk)
    candidate = "".join(blocks)

    # Vérifie AVANT d'écrire le cache
    test = ssl.create_default_context(cafile=certifi.where())
    test.load_verify_locations(cadata=candidate)
    test.verify_flags &= ~getattr(ssl, "VERIFY_X509_PARTIAL_CHAIN", 0)
    _probe(test, host, port, timeout)  # lève si toujours invalide

    try:
        _write_atomic(cache_file, candidate)
    except OSError:
        pass  # cache non inscriptible : on fonctionne quand même pour cette exécution
    return test
