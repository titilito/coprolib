#!/usr/bin/env python3
"""Récupère l'historique de consommation d'eau (compteur officiel) via pyeauidf.

Identifiants lus depuis les variables d'environnement EAUIDF_EMAIL / EAUIDF_PASSWORD
(déjà injectées par env.php côté PHP appelant). Affiche un JSON sur stdout :
  {
    "meter_reference": "...",
    "price_per_m3": 4.2,
    "records": [{"date": "YYYY-MM-DD", "meter_reading": 1234.567,
                 "consumption_liters": 42.0, "is_estimated": false}, ...]
  }
En cas d'erreur : message JSON sur stderr + code de sortie non nul.
"""
from __future__ import annotations

import argparse
import asyncio
import json
import os
import sys
from datetime import date
from pathlib import Path

import pyeauidf.client as _pyeauidf_client
from pyeauidf.client import AuthenticationError, EauIDFClient, EauIDFError, TimeStep

from tls_aia import ssl_context_for

_HOST = "connexion.leaudiledefrance.fr"
_CHAIN_CACHE = Path(__file__).resolve().parent.parent / "api" / "_cache" / "eauidf_ca_chain.pem"

# Le portail Salesforce renvoie parfois une erreur technique passagère
# (ex. NullPointerException dans getHistoriqueIndex2) : on réessaie.
_RETRY_DELAYS = (10, 30)


def _install_ssl_context() -> None:
    """Remplace l'intermédiaire figé de pyeauidf par une chaîne complétée via AIA.

    Le serveur n'envoie pas son certificat intermédiaire ; pyeauidf en embarque
    un en dur, qui devient faux à chaque changement d'autorité côté Eau IDF.
    """
    _pyeauidf_client._SSL_CONTEXT = ssl_context_for(_HOST, _CHAIN_CACHE)


async def fetch(start: str | None, end: str | None) -> dict:
    username = os.environ.get("EAUIDF_EMAIL", "")
    password = os.environ.get("EAUIDF_PASSWORD", "")
    if not username or not password:
        raise SystemExit("EAUIDF_EMAIL / EAUIDF_PASSWORD manquants dans l'environnement")

    start_date = date.fromisoformat(start) if start else None
    end_date = date.fromisoformat(end) if end else None

    async with EauIDFClient(username, password) as client:
        contracts = await client.get_contracts()
        if not contracts:
            raise EauIDFError("Aucun contrat actif trouvé pour ce compte")
        contract_id = contracts[0]

        details = await client.get_contract_details(contract_id)
        compte_info = details.get("compteInfo", [])
        meter_reference = compte_info[0]["ELEMB"] if compte_info else None

        data = await client.get_daily_consumption(
            contract_id=contract_id,
            start_date=start_date,
            end_date=end_date,
            time_step=TimeStep.DAILY,
        )

        return {
            "meter_reference": meter_reference,
            "price_per_m3": data.price_per_m3,
            "records": [
                {
                    "date": r.date.strftime("%Y-%m-%d"),
                    "meter_reading": r.meter_reading,
                    "consumption_liters": r.consumption_liters,
                    "is_estimated": r.is_estimated,
                }
                for r in data.records
            ],
        }


async def run(start: str | None, end: str | None) -> dict:
    _install_ssl_context()
    last_exc: Exception | None = None
    for attempt, delay in enumerate((0, *_RETRY_DELAYS)):
        if delay:
            await asyncio.sleep(delay)
        try:
            return await fetch(start, end)
        except AuthenticationError:
            raise  # identifiants invalides : inutile d'insister
        except Exception as exc:  # noqa: BLE001
            last_exc = exc
            print(f"tentative {attempt + 1} échouée: {exc}", file=sys.stderr)
    assert last_exc is not None
    raise last_exc


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--start", default=None)
    parser.add_argument("--end", default=None)
    args = parser.parse_args()

    try:
        result = asyncio.run(run(args.start, args.end))
    except Exception as exc:  # noqa: BLE001 - on relaie tout vers stderr pour PHP
        print(json.dumps({"error": str(exc)}), file=sys.stderr)
        sys.exit(1)

    print(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    main()
