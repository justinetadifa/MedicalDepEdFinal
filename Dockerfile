FROM php:8.2-apache-bookworm

ENV ALLOW_REMOTE=1 \
    PORT=8080 \
    STORAGE_DIR=/var/data/deped-medical-v2-data \
    OCR_URL=http://127.0.0.1:8765 \
    DEMO_MODE=true \
    TIMEZONE=Asia/Manila

RUN apt-get update && apt-get install -y --no-install-recommends \
        python3 \
        python3-venv \
        python3-pip \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libglib2.0-0 \
        libgl1 \
        libgomp1 \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# PHP upload & OCR timeout tuning for phone camera photos and multi-page PDFs
RUN { \
    echo 'upload_max_filesize = 20M'; \
    echo 'post_max_size = 25M'; \
    echo 'max_execution_time = 120'; \
    echo 'memory_limit = 256M'; \
    echo 'expose_php = Off'; \
} > /usr/local/etc/php/conf.d/deped-portal.ini

WORKDIR /var/www/html

# Install Python RapidOCR dependencies first for better Docker layer caching and verify import
COPY ocr/requirements.txt /var/www/html/ocr/requirements.txt
RUN python3 -m venv /opt/ocr-venv \
    && /opt/ocr-venv/bin/pip install --no-cache-dir --upgrade pip \
    && /opt/ocr-venv/bin/pip install --no-cache-dir -r /var/www/html/ocr/requirements.txt \
    && /opt/ocr-venv/bin/python -c "from rapidocr_onnxruntime import RapidOCR; RapidOCR(); print('RapidOCR ready')"

COPY . /var/www/html
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

RUN sed -i 's/\r$//' /var/www/html/docker/start.sh \
    && chmod +x /var/www/html/docker/start.sh \
    && mkdir -p /var/data/deped-medical-v2-data \
    && chown -R www-data:www-data /var/data/deped-medical-v2-data /var/www/html

EXPOSE 8080

CMD ["/var/www/html/docker/start.sh"]
