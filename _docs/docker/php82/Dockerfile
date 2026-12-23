FROM php:8.2-apache-bookworm AS heif-builder

# Само конверторът ползва новата libheif за HEIC от iOS 18.
RUN apt-get update && apt-get install -y --no-install-recommends \
    cmake libde265-dev libjpeg62-turbo-dev libpng-dev libaom-dev libdav1d-dev
WORKDIR /build
RUN curl -fsSL https://github.com/strukturag/libheif/releases/download/v1.21.2/libheif-1.21.2.tar.gz -o libheif.tar.gz \
    && echo "75f530b7154bc93e7ecf846edfc0416bf5f490612de8c45983c36385aa742b42  libheif.tar.gz" | sha256sum -c - \
    && tar -xzf libheif.tar.gz --strip-components=1 \
    && CXXFLAGS="$PHP_CFLAGS" LDFLAGS="$PHP_LDFLAGS" cmake -S . -B build -DCMAKE_BUILD_TYPE=Release \
        -DBUILD_SHARED_LIBS=OFF -DENABLE_PLUGIN_LOADING=OFF -DBUILD_TESTING=OFF \
        -DWITH_DAV1D=ON -DWITH_AOM_ENCODER=OFF \
    && cmake --build build --target heif-dec --parallel 3

FROM php:8.2-apache-bookworm

# --- Linux tools  ---
RUN apt-get update && apt-get install -y --no-install-recommends \
    git curl wget file unzip zip inkscape imagemagick librsvg2-bin libheif-examples nodejs \
    libzip-dev \
    libicu-dev \
    libxml2-dev \
    libonig-dev \
    libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
    libkrb5-dev libc-client2007e-dev \
    libcurl4-openssl-dev \
    && rm -rf /var/lib/apt/lists/*

COPY --from=heif-builder /build/build/examples/heif-dec /usr/local/bin/heif-dec
RUN ln -s heif-dec /usr/local/bin/heif-convert \
    && heif-convert --list-decoders | grep -q libde265

# --- Apache modules ---
RUN a2enmod rewrite headers

# --- PHP extensions ---
# mysqli, mbstring, soap, exif, gd, calendar, zip, intl
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        mysqli mbstring soap exif gd calendar zip intl ftp

# imap (+ calendar is already installed above)
RUN docker-php-ext-configure imap --with-kerberos --with-imap-ssl \
    && docker-php-ext-install -j$(nproc) imap

# --- Composer ---
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# --- Configs ---
COPY php82/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY php82/vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/ef_root

COPY php82/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
ENTRYPOINT ["entrypoint.sh"]

