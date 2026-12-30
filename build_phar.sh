#!/bin/bash
set -e

echo "Building Sitemap Generator PHAR..."
echo "Note: builder runs on PHP 8.3, target runtime is PHP 8.2+."

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BUILD_DIR="$(mktemp -d "${TMPDIR:-/tmp}/sitemapgenerator-build.XXXXXX")"
BOX_CONTEXT="$(mktemp -d "${TMPDIR:-/tmp}/sitemapgenerator-box.XXXXXX")"
trap 'rm -rf "$BUILD_DIR" "$BOX_CONTEXT"' EXIT

read_real_ids() {
    if [ -r /proc/self/status ]; then
        local uid gid
        uid="$(awk '/^Uid:/ {print $2}' /proc/self/status)"
        gid="$(awk '/^Gid:/ {print $2}' /proc/self/status)"
        if [ -n "$uid" ] && [ -n "$gid" ]; then
            HOST_UID="$uid"
            HOST_GID="$gid"
            return
        fi
    fi
    HOST_UID="$(id -u)"
    HOST_GID="$(id -g)"
}

# Под fakeroot (dpkg-buildpackage) id -u возвращает 0, поэтому берём реальные UID/GID из /proc.
read_real_ids

# 1. Собираем чистый build-контекст: исходники и composer-файлы (без vendor с хоста).
cp -a bin src composer.json build_phar.json "$BUILD_DIR"/
if [ -f composer.lock ]; then
    cp -a composer.lock "$BUILD_DIR"/
else
    echo "Warning: composer.lock not found; dependencies will be resolved fresh in build context."
fi

# 2. Готовим box-компилятор (локальный build_phar.phar или скачиваем при отсутствии).
if [ -f "build_phar.phar" ]; then
    echo "Found local build_phar.phar, will use it"
    cp build_phar.phar "$BOX_CONTEXT/build_phar.phar"
else
    echo "build_phar.phar not found locally, downloading box 4.7.0..."
    curl -fLsS https://github.com/box-project/box/releases/download/4.7.0/box.phar \
        -o "$BOX_CONTEXT/build_phar.phar"
fi

# 3. Собираем builder-образ: composer:2.7 (PHP 8.3 + composer + unzip/zip/xmlwriter/zlib).
#    Если образа или базового composer:2.7 нет — Docker соберёт/скачает их с нуля.
cat > "$BOX_CONTEXT/Dockerfile" <<'DOCKERFILE'
FROM composer:2.7
COPY build_phar.phar /usr/local/bin/build_phar
RUN chmod +x /usr/local/bin/build_phar
WORKDIR /app
DOCKERFILE

echo "Building builder image..."
docker build -f "$BOX_CONTEXT/Dockerfile" -t sitemapgenerator-builder "$BOX_CONTEXT"
rm -rf "$BOX_CONTEXT"

# 4. Ставим production-зависимости внутри контейнера по composer.lock.
#    Запуск от UID/GID хоста, чтобы vendor и результат во временном каталоге не были root-owned.
echo "Installing production dependencies inside builder container..."
docker run --rm \
    --user "${HOST_UID}:${HOST_GID}" \
    -e HOME=/tmp \
    -e COMPOSER_HOME=/tmp/composer \
    -v "$BUILD_DIR":/app \
    -w /app \
    sitemapgenerator-builder \
    composer install \
        --no-dev \
        --optimize-autoloader \
        --classmap-authoritative \
        --ignore-platform-reqs \
        --prefer-dist

# 5. Компилируем PHAR.
echo "Running build..."
docker run --rm \
    --user "${HOST_UID}:${HOST_GID}" \
    -e HOME=/tmp \
    -v "$BUILD_DIR":/app \
    -w /app \
    sitemapgenerator-builder \
    build_phar compile --config build_phar.json

# 6. Возвращаем готовый PHAR в проект и проверяем.
if [ -f "$BUILD_DIR/sitemapgenerator.phar" ]; then
    cp "$BUILD_DIR/sitemapgenerator.phar" "$PROJECT_DIR/sitemapgenerator.phar"
    chmod 0755 "$PROJECT_DIR/sitemapgenerator.phar"
    echo "PHAR ready:"
    ls -lh "$PROJECT_DIR/sitemapgenerator.phar"
else
    echo "Error: sitemapgenerator.phar was not created."
    exit 1
fi
