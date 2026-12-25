#!/bin/bash
set -e

echo "Building Sitemap Generator PHAR..."
echo "Note: builder runs on PHP 8.3, target runtime is PHP 8.2+."

PROJECT_DIR="$(pwd)"
BUILD_DIR="$(mktemp -d "${TMPDIR:-/tmp}/sitemapgenerator-build.XXXXXX")"
BOX_CONTEXT="$(mktemp -d "${TMPDIR:-/tmp}/sitemapgenerator-box.XXXXXX")"
trap 'rm -rf "$BUILD_DIR" "$BOX_CONTEXT"' EXIT

# 1. Собираем чистый build-контекст: исходники и composer-файлы.
cp -a bin src composer.json composer.lock build_phar.json "$BUILD_DIR"/

# 2. Готовим box-компилятор (локальный build_phar.phar или скачиваем при отсутствии).
if [ -f "build_phar.phar" ]; then
    echo "Found local build_phar.phar, will use it"
    cp build_phar.phar "$BOX_CONTEXT/build_phar.phar"
else
    echo "build_phar.phar not found locally, downloading box 4.7.0..."
    curl -fLsS https://github.com/box-project/box/releases/download/4.7.0/box.phar \
        -o "$BOX_CONTEXT/build_phar.phar"
fi

# 3. Зависимости готовим на хосте, а не внутри Docker:
#    в контейнере не нужны apt-get/git/curl, сборка не зависит от Debian-репозиториев.
if [ -d vendor ] && [ -f vendor/autoload.php ]; then
    echo "   Using existing vendor directory..."
    cp -a vendor "$BUILD_DIR/vendor"
elif command -v composer >/dev/null 2>&1; then
    echo "   Installing production dependencies with host composer..."
    (cd "$BUILD_DIR" && composer install \
        --no-dev --optimize-autoloader --classmap-authoritative \
        --no-interaction --ignore-platform-reqs)
else
    echo "Error: vendor/ not found and composer is not installed. Run: composer install" >&2
    exit 1
fi

# 4. Собираем минимальный builder-образ: PHP 8.3 + composer из официального образа
#    (COPY --from, без apt-get). Только после этого компилируем PHAR.
cat > "$BOX_CONTEXT/Dockerfile" <<'DOCKERFILE'
FROM composer:latest AS composer_bin

FROM php:8.3-cli
COPY --from=composer_bin /usr/bin/composer /usr/local/bin/composer
COPY build_phar.phar /usr/local/bin/build_phar
RUN chmod +x /usr/local/bin/build_phar
WORKDIR /app
DOCKERFILE

echo "Building builder image..."
docker build -f "$BOX_CONTEXT/Dockerfile" -t sitemapgenerator-builder "$BOX_CONTEXT"
rm -rf "$BOX_CONTEXT"

echo "Running build..."
docker run --rm \
    -v "$BUILD_DIR":/app \
    -w /app \
    sitemapgenerator-builder \
    sh -c "build_phar compile --config build_phar.json"

# 5. Возвращаем готовый PHAR в проект и проверяем.
if [ -f "$BUILD_DIR/sitemapgenerator.phar" ]; then
    cp "$BUILD_DIR/sitemapgenerator.phar" "$PROJECT_DIR/sitemapgenerator.phar"
    chmod 0755 "$PROJECT_DIR/sitemapgenerator.phar"
    echo "PHAR ready:"
    ls -lh "$PROJECT_DIR/sitemapgenerator.phar"
else
    echo "Error: sitemapgenerator.phar was not created."
    exit 1
fi
