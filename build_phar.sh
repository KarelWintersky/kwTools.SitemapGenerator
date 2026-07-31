#!/bin/bash
set -e

echo "Building Sitemap Generator PHAR (2.99.x)..."
echo "Note: builder runs on PHP 8.3, target runtime is PHP 8.2+."

# 1. Create temporary Dockerfile
TMP_DOCKERFILE="Dockerfile.builder.tmp"
if [ -f "build_phar.phar" ]; then
    echo "Found local build_phar.phar, will COPY it into image"
    BOX_COPY="COPY build_phar.phar /usr/local/bin/build_phar"
    BOX_CHMOD="RUN chmod +x /usr/local/bin/build_phar"
else
    echo "build_phar.phar not found locally, will download from GitHub"
    BOX_COPY=""
    BOX_CHMOD="RUN curl -LSs https://github.com/box-project/box/releases/download/4.6.7/box.phar -o /usr/local/bin/build_phar && chmod +x /usr/local/bin/build_phar"
fi

cat > "$TMP_DOCKERFILE" << DOCKERFILE
FROM php:8.3-cli

# minimal builder: git+unzip+curl for composer; sodium already built into php:8.3-cli (needed by box)
RUN apt-get update && apt-get install -y \\
        git unzip curl && \\
    rm -rf /var/lib/apt/lists/*

RUN git config --global --add safe.directory '*'

COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer

${BOX_COPY}
${BOX_CHMOD}

WORKDIR /app
DOCKERFILE

# 2. Build the builder image
echo "Building builder image..."
docker build -f "$TMP_DOCKERFILE" -t sitemapgenerator-builder .
rm -f "$TMP_DOCKERFILE"

# 3. Get current user UID/GID
CURRENT_UID=$(id -u)
CURRENT_GID=$(id -g)

# 4. Run build inside container
echo "Running build..."
docker run --rm \
    -v "$(pwd)":/app \
    -e HOST_UID=$CURRENT_UID \
    -e HOST_GID=$CURRENT_GID \
    sitemapgenerator-builder sh -c "
        echo '   Installing dependencies...' && \
        composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction --ignore-platform-reqs && \
        echo '   Compiling PHAR...' && \
        build_phar compile --config build_phar.json && \
        echo '   Fixing permissions...' && \
        chown \${HOST_UID}:\${HOST_GID} /app/sitemapgenerator.phar && \
        echo 'Done!'
    "

# 5. Verify
if [ -f "sitemapgenerator.phar" ]; then
    echo "PHAR ready:"
    ls -lh sitemapgenerator.phar
else
    echo "Error: sitemapgenerator.phar was not created."
    exit 1
fi
