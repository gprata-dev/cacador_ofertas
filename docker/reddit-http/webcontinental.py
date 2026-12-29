import base64
import hashlib
import io
import json
import os
import re
import subprocess
import threading
import unicodedata

from curl_cffi import requests
from PIL import Image, ImageOps


WEBCONTINENTAL_URL = "https://www.webcontinental.com.br/caixa-misteriosa"
WEBCONTINENTAL_ORIGIN = "https://www.webcontinental.com.br"
WEBCONTINENTAL_BOXES_URL = WEBCONTINENTAL_ORIGIN + "/_v/private/box-showcase"
Image.MAX_IMAGE_PIXELS = 2_000_000


def classify_text(text, green_button):
    normalized = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode().lower()
    compact = re.sub(r"[^a-z]", "", normalized)
    states = []
    if "expirada" in compact:
        states.append("expired")
    if "embreve" in compact or "aguarde" in compact:
        states.append("upcoming")
    if "compraragora" in compact or "compreagora" in compact:
        states.append("available" if green_button else "unknown")
    return states[0] if len(states) == 1 else "unknown"


def inspect_image(content):
    try:
        with Image.open(io.BytesIO(content)) as source:
            if source.width < 16 or source.height < 16 or source.width * source.height > Image.MAX_IMAGE_PIXELS:
                raise ValueError("Imagem da caixa excede o limite de tamanho.")
            image = source.convert("RGB")
    except (Image.DecompressionBombError, OSError) as error:
        raise ValueError("Imagem da caixa inválida.") from error

    digest = hashlib.sha256()
    digest.update(f"{image.width}x{image.height}:".encode())
    digest.update(image.tobytes())
    image_hash = digest.hexdigest()
    return image, image_hash


def read_text(image, button=False):
    scale = min(1000 / image.width, 1600 / image.height)
    resample = Image.Resampling.LANCZOS if button else Image.Resampling.BICUBIC
    resized = image.resize((max(1, round(image.width * scale)), max(1, round(image.height * scale))), resample)
    prepared = ImageOps.autocontrast(ImageOps.grayscale(resized))
    if button:
        prepared = ImageOps.invert(prepared)
    output = io.BytesIO()
    prepared.save(output, format="PNG")
    command = ["tesseract", "stdin", "stdout", "-l", "por", "--psm", "7" if button else "11"]
    if button:
        command.extend(["-c", "thresholding_method=2"])
    process = subprocess.run(
        command,
        input=output.getvalue(), capture_output=True, timeout=12,
        env={**os.environ, "OMP_THREAD_LIMIT": "1"},
    )
    if process.returncode != 0:
        raise RuntimeError("Falha ao reconhecer o texto da caixa.")
    return process.stdout.decode("utf-8", errors="replace").strip()


def recognize_image(image):
    width, height = image.size
    footer = image.crop((0, int(height * 0.55), width, height))
    pixels = footer.resize((100, 100)).get_flattened_data()
    green = sum(g > 95 and g > r * 1.3 and g > b * 1.2 for r, g, b in pixels) >= 100
    text = read_text(footer)
    status = classify_text(text, green)
    if status == "unknown":
        button = image.crop((int(width * 0.1), int(height * 0.75), int(width * 0.9), int(height * 0.96)))
        text += "\n" + read_text(button, button=True)
        status = classify_text(text, green)
    return {"status": status, "ocr_text": text}


class WebcontinentalClient:
    def __init__(self):
        self.session = requests.Session(impersonate="chrome")
        self.lock = threading.Lock()
        self.last_hash = None
        self.last_result = None

    def fetch_featured_box(self, browser_data):
        if not browser_data or len(browser_data) > 8192:
            raise ValueError("Configure browser_data em config/webcontinental.php.")
        profile = json.loads(base64.b64decode(browser_data, validate=True))
        if not isinstance(profile, dict) or not isinstance(profile.get("a"), str):
            raise ValueError("Dados do navegador da Webcontinental inválidos.")
        languages = profile.get("c", ["pt-BR"])
        if not isinstance(languages, list) or any(not isinstance(value, str) for value in languages):
            raise ValueError("Idiomas do navegador da Webcontinental inválidos.")
        headers = {
            "User-Agent": profile["a"],
            "Accept-Language": ",".join(languages),
            "Origin": WEBCONTINENTAL_ORIGIN,
            "Referer": WEBCONTINENTAL_URL,
        }
        with self.lock:
            response = self.session.post(
                WEBCONTINENTAL_BOXES_URL, json={"d": browser_data}, headers=headers,
                timeout=20, allow_redirects=False,
            )
            if response.status_code != 200:
                raise RuntimeError(f"Lista de caixas retornou HTTP {response.status_code}.")
            boxes = response.json()
            if not isinstance(boxes, list):
                raise ValueError("A lista de caixas retornou um formato inesperado.")
            if not boxes:
                return {"status": "empty", "boxes_count": 0, "image_hash": None, "ocr_text": ""}
            path = boxes[0].get("imagem", "") if isinstance(boxes[0], dict) else ""
            if not isinstance(path, str) or not re.fullmatch(r"/_v/private/box-img/[A-Za-z0-9_-]+", path):
                raise ValueError("Endereço da primeira imagem inválido.")
            response = self.session.get(
                WEBCONTINENTAL_ORIGIN + path, headers=headers, timeout=20, allow_redirects=False,
            )
            if response.status_code != 200 or not response.headers.get("Content-Type", "").startswith("image/"):
                raise RuntimeError(f"Imagem da caixa indisponível (HTTP {response.status_code}).")
            if len(response.content) > 8_000_000:
                raise ValueError("Arquivo da imagem excede o limite de tamanho.")
            image, image_hash = inspect_image(response.content)
            if image_hash != self.last_hash:
                result = recognize_image(image)
                self.last_hash = image_hash
                self.last_result = result
            return {**self.last_result, "image_hash": image_hash, "boxes_count": len(boxes)}