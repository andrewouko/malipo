# The PHP image for api and worker. It installs PHP and its extensions only: the code is mounted by compose.

# Official PHP 8.4, command-line flavour (no Apache or FPM: `artisan serve` is the web server in dev).
FROM php:8.4-cli

# System libraries, then the PHP extensions built on them. One RUN = one layer, so the cleanup at the end
# happens in the same layer and the apt cache never ends up in the image.
#   git, unzip   used by composer to fetch packages
#   libpq-dev    needed to build pdo_pgsql (Postgres driver)
#   libzip-dev   needed to build zip
#   bcmath       exact decimal maths;  pcntl  lets queue:work handle signals and job timeouts
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev \
 && docker-php-ext-install pdo_pgsql zip bcmath pcntl && rm -rf /var/lib/apt/lists/*

# Take just the composer binary out of the official composer image (a multi-stage copy).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# As late as possible we create a non-root user and switch to it, protects against a different UID/GID on the host machine. The user/group IDs are passed from compose.yaml, so files created by the container are owned by the host user.
ARG USER_ID=1000
ARG GROUP_ID=1000
RUN groupadd -g ${GROUP_ID} app && useradd -m -u ${USER_ID} -g app app
USER app

WORKDIR /app
# No COPY of the code and no CMD: compose mounts ./laravel at /app and gives each service its command.
