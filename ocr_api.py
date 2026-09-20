from flask import Flask, request, jsonify
from flask_cors import CORS
import pytesseract
from pdf2image import convert_from_bytes
from PIL import Image, ImageEnhance, ImageFilter
import io
import re
import json

app = Flask(__name__)
CORS(app, resources={r"/*": {"origins": "http://192.168.1.45"}})


@app.route("/extract-ocr", methods=["POST"])
def extract_ocr():
    if "file" not in request.files:
        return jsonify({"error": "Aucun fichier reçu"}), 400

    file = request.files["file"]

    # Vérifier si c'est un PDF ou une image
    if file.filename.lower().endswith(".pdf"):
        images = convert_from_bytes(file.read(), first_page=1, last_page=1)  # SEULEMENT LA PREMIÈRE PAGE
    else:
        images = [Image.open(file)]  # Cas où c'est une image

    extracted_text = ""

    for image in images:
        # Prétraitement rapide pour OCR plus précis et rapide
        image = image.convert("L")  # Niveaux de gris
        enhancer = ImageEnhance.Contrast(image)
        image = enhancer.enhance(1.5)  # Moins agressif pour rapidité

        extracted_text = pytesseract.image_to_string(image, lang="fra")  # Analyse juste la première page

    response_data = analyze_text(extracted_text)
    response_json = json.dumps(response_data, ensure_ascii=False)
    return app.response_class(response=response_json, mimetype='application/json')




def analyze_text(text):
    """ Extrait les infos utiles du texte brut OCR """

    def normalize_amount(raw):
        if not raw:
            return None
        s = raw.strip()
        s = s.replace(' ', '').replace('.', '').replace(',', '.')
        try:
            return round(float(s), 2)
        except Exception:
            return None

    def normalize_amount_tail(raw):
        if not raw:
            return None
        m = re.match(r'^\s*(\d{1,3})(?:[ .])(\d{3})([,.]\d{2})\s*$', raw)
        if not m:
            return None
        tail = f"{m.group(2)}{m.group(3)}"
        return normalize_amount(tail)

    # Normalise le texte (euro mal encodé, \n littéraux, espaces)
    text = text.replace('\u20ac', '€').replace('', '€')
    text = text.replace('\\n', ' ').replace('\\r', ' ')
    text = re.sub(r'\s+', ' ', text)

    # Liste élargie des émetteurs potentiels
    emetteurs_possibles = [
        "Franciliane",
        "EDF", "ENGIE", "TotalEnergies", "Véolia", "Suez", "GRDF", "ENEDIS",
        "MACIF", "MAIF", "Groupama", "Crédit Agricole", "AXA", "Allianz", "Generali",
        "Veolia", "Orange", "Bouygues", "SFR", "Free", "Eau de Paris", "SAUR",
        "SEDIF"
    ]

    emetteur = "Non détecté"
    for em in emetteurs_possibles:
        if re.search(r"\b" + re.escape(em) + r"\b", text, re.IGNORECASE):
            emetteur = em
            break  # On s'arrête dès qu'on trouve un match

    # Recherche d'une date (formats : 20/07/23, 12-01-2024, 21.01.2026, etc.)
    date = "Non détectée"
    date_match = re.search(r"(?:émise|emise)\s+le[^0-9]{0,40}(\d{1,2}[./\-]\d{1,2}[./\-]\d{2,4})", text, re.IGNORECASE)
    if not date_match:
        date_match = re.search(r"\b(\d{1,2}[./\-]\d{1,2}[./\-]\d{2,4})\b", text)
    if date_match:
        date = date_match.group(1)

    # EDF : date en toutes lettres (ex: "Paris, le 11 août 2025")
    if emetteur == "EDF" and date == "Non détectée":
        months = {
            "janvier": "01", "février": "02", "fevrier": "02", "mars": "03",
            "avril": "04", "mai": "05", "juin": "06", "juillet": "07",
            "août": "08", "aout": "08", "septembre": "09", "octobre": "10",
            "novembre": "11", "décembre": "12", "decembre": "12"
        }
        m = re.search(r"\b(\d{1,2})\s+(janvier|février|fevrier|mars|avril|mai|juin|juillet|août|aout|septembre|octobre|novembre|décembre|decembre)\s+(\d{4})\b", text, re.IGNORECASE)
        if m:
            dd = m.group(1).zfill(2)
            mm = months.get(m.group(2).lower(), "01")
            yyyy = m.group(3)
            date = f"{dd}/{mm}/{yyyy}"

    # Préparer la liste de montants détectés (pour heuristiques)
    all_amounts_raw = re.findall(r"(\d{1,3}(?:[ .]\d{3})*(?:[,.]\d{2}))", text)
    all_amounts_vals = [normalize_amount(a) for a in all_amounts_raw]
    all_amounts_vals = [a for a in all_amounts_vals if a is not None and 0.1 < a < 100000]
    all_amounts_set = set(all_amounts_vals)

    def adjust_large_amount(raw, val):
        if val is None:
            return None
        if val >= 10000:
            tail = normalize_amount_tail(raw)
            if tail is not None and (tail in all_amounts_set or tail < 5000):
                return tail
        return val

    # Recherche d'un montant TTC (formats : 123,45 €, 123.45 EUR, 345,46  TTC)
    montant = "Non détecté"
    montant_val = None
    montant_match = re.search(r"(-?\d{1,3}(?:[ .]\d{3})*(?:[,.]\d{2}))\s*(?:€|EUR|EUROS?|[\u20ac])?\s*(?:TTC|T\.T\.C\.)", text, re.IGNORECASE)
    if not montant_match:
        montant_match = re.search(r"(?:TOTAL\s*TTC|TTC)\s*[:=]?\s*(-?\d{1,3}(?:[ .]\d{3})*(?:[,.]\d{2}))", text, re.IGNORECASE)
    if montant_match:
        raw = montant_match.group(1)
        montant_val = adjust_large_amount(raw, normalize_amount(raw))

    # EDF : montants spécifiques (ex: "Montant total en votre faveur 33,90 €", "Facture TTC -33,90 €")
    if emetteur == "EDF":
        edf_patterns = [
            r"Montant\s+total(?:\s+en\s+votre\s+faveur)?\s*[:=]?\s*(-?\d{1,3}(?:[ .]\d{3})*(?:[,.]\d{2}))",
            r"Facture\s*TTC\s*[:=]?\s*(-?\d{1,3}(?:[ .]\d{3})*(?:[,.]\d{2}))",
            r"Montant\s+total\s+TTC\s*[:=]?\s*(-?\d{1,3}(?:[ .]\d{3})*(?:[,.]\d{2}))"
        ]
        for pat in edf_patterns:
            m = re.search(pat, text, re.IGNORECASE)
            if m:
                raw = m.group(1)
                edf_val = normalize_amount(raw)
                if edf_val is not None:
                    montant_val = edf_val
                    break

    if montant_val is None:
        # Fallback : plus gros montant avec décimales (plafonné si possible)
        if all_amounts_vals:
            under_cap = [a for a in all_amounts_vals if a <= 10000]
            montant_val = max(under_cap) if under_cap else max(all_amounts_vals)

    if montant_val is not None:
        montant = f"{montant_val:.2f} €"

    return {
        "emetteur": emetteur,
        "date": date,
        "montant": montant,
        "montant_value": montant_val
    }


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=5001)
