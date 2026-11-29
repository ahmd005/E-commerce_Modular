FROM clegginabox/php-grpc:8.2-fpm

WORKDIR /var/www

RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    zlib1g-dev \
    libzip-dev \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip

# لم يعد هناك حاجة لـ pecl install grpc؛ الصورة تحتوي عليه بالفعل
# إذا كنت بحاجة إلى protobuf، لا يزال بإمكانك تثبيته عبر pecl
RUN pecl install protobuf && docker-php-ext-enable protobuf

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

COPY . .

EXPOSE 9000
CMD ["php-fpm"]