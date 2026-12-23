FROM docker.io/library/python:3.12-alpine

RUN apk add --no-cache \
        mariadb-client \
        mariadb-connector-c \
        zstd \
        su-exec \
    && pip install --no-cache-dir cryptography

WORKDIR /app

COPY docker/backup-service/server.py /app/server.py
COPY docker/backup-service/entrypoint.sh /usr/local/bin/backup-entrypoint.sh

RUN chmod 755 /usr/local/bin/backup-entrypoint.sh /app/server.py

EXPOSE 8090

ENTRYPOINT ["/usr/local/bin/backup-entrypoint.sh"]
CMD ["python3", "-u", "/app/server.py"]
