FROM php:8.3-cli

# 画像処理(GD)用。WebP/JPEG を有効にしてビルドする。
RUN apt-get update \
 && apt-get install -y --no-install-recommends libwebp-dev libjpeg-dev libpng-dev \
 && docker-php-ext-configure gd --with-webp --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" gd \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY . /app
RUN mkdir -p var public/uploads && chown -R www-data:www-data var public/uploads
USER www-data

EXPOSE 8000
# 開発用サーバー。本番では nginx + php-fpm などに置き換える(README参照)。
CMD ["php", "-d", "upload_max_filesize=6M", "-d", "post_max_size=8M", "-S", "0.0.0.0:8000", "-t", "public"]
