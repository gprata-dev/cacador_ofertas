FROM python:3.12-slim

RUN pip install --no-cache-dir curl_cffi==0.17.0

RUN apt-get update \
    && apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-por \
    && rm -rf /var/lib/apt/lists/* \
    && pip install --no-cache-dir Pillow==13.0.0

WORKDIR /app
COPY server.py webcontinental.py ./

CMD ["python", "-u", "server.py"]