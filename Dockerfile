FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        unzip \
        wget \
    && (apt-get install -y --no-install-recommends libaio1t64 || apt-get install -y --no-install-recommends libaio1) \
    && rm -rf /var/lib/apt/lists/* \
    && libaio_so="$(find / -maxdepth 5 -name 'libaio.so.1t64*' 2>/dev/null | head -n1)" \
    && if [ -n "$libaio_so" ] && [ ! -e "$(dirname "$libaio_so")/libaio.so.1" ]; then \
         ln -s "$(basename "$libaio_so")" "$(dirname "$libaio_so")/libaio.so.1"; \
       fi \
    && ldconfig

# Oracle Instant Client (필요: oci8 / pdo_oci 확장이 Oracle DB에 접속하기 위해 사용)
RUN mkdir -p /opt/oracle && \
    wget -q https://download.oracle.com/otn_software/linux/instantclient/2115000/instantclient-basiclite-linux.x64-21.15.0.0.0dbru.zip -O /tmp/instantclient-basic.zip && \
    wget -q https://download.oracle.com/otn_software/linux/instantclient/2115000/instantclient-sdk-linux.x64-21.15.0.0.0dbru.zip -O /tmp/instantclient-sdk.zip && \
    unzip -q /tmp/instantclient-basic.zip -d /opt/oracle && \
    unzip -q /tmp/instantclient-sdk.zip -d /opt/oracle && \
    rm /tmp/instantclient-basic.zip /tmp/instantclient-sdk.zip && \
    echo /opt/oracle/instantclient_21_15 > /etc/ld.so.conf.d/oracle-instantclient.conf && \
    ldconfig

ENV LD_LIBRARY_PATH=/opt/oracle/instantclient_21_15

RUN docker-php-source extract && \
    echo "instantclient,/opt/oracle/instantclient_21_15" | pecl install oci8 && \
    docker-php-ext-enable oci8 && \
    docker-php-ext-configure pdo_oci --with-pdo-oci=instantclient,/opt/oracle/instantclient_21_15 && \
    docker-php-ext-install pdo_oci && \
    docker-php-source delete

RUN a2enmod rewrite
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

COPY my-carrot-market /var/www/html/my-carrot-market

RUN chown -R www-data:www-data /var/www/html/my-carrot-market
