import fitz  # PyMuPDF pour lire les PDF
import pytesseract
from pdf2image import convert_from_path
import os
import sys
import mysql.connector

# Configuration de la connexion MySQL
DB_CONFIG = {
    "host": "localhost",
    "user": "root",
    "password": "password",
    "database": "nom_de_ta_db"
}

# Emplacement de Tesseract (à adapter selon ton OS)
pytesseract.pytesseract.tesseract_cmd = "/usr/bin/tesseract"

def extract_text_from_pdf(pdf_path):
    """ Vérifie si l'OCR est natif, sinon applique Tesseract """
    doc = fitz.open(pdf_path)
    extracted_text = ""

    for page in doc:
        text = page.get_text("text")  # Extraction du texte natif
        if text.strip():
            extracted_text += text + "\n"

    if extracted_text.strip():
        print("OCR natif détecté ✅")
        return extracted_text

    print("Aucun OCR natif détecté ❌ - Lancement de Tesseract...")

    # Si aucun texte natif n'est trouvé, utiliser Tesseract
    ocr_text = ""
    images = convert_from_path(pdf_path)
    for image in images:
        ocr_text += pytesseract.image_to_string(image, lang="fra") + "\n"

    return ocr_text.strip()

def update_ocr_text(document_id, ocr_text):
    """ Met à jour la base de données avec le texte OCR extrait """
    connection = mysql.connector.connect(**DB_CONFIG)
    cursor = connection.cursor()

    query = "UPDATE documents SET ocr_text = %s WHERE id = %s"
    cursor.execute(query, (ocr_text, document_id))
    connection.commit()

    cursor.close()
    connection.close()
    print(f"OCR stocké dans la DB pour document ID {document_id} ✅")

if __name__ == "__main__":
    if len(sys.argv) < 3:
        print("Usage: python ocr_processor.py <document_id> <pdf_path>")
        sys.exit(1)

    document_id = sys.argv[1]
    pdf_path = sys.argv[2]

    ocr_text = extract_text_from_pdf(pdf_path)

    if ocr_text:
        update_ocr_text(document_id, ocr_text)
    else:
        print("Aucune donnée OCR extraite ❌")
