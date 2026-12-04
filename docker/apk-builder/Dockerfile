FROM docker.io/library/python:3.12-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        gosu \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY docker/apk-builder/server.py /app/server.py
COPY docker/apk-builder/entrypoint.sh /usr/local/bin/apk-builder-entrypoint.sh

RUN chmod 755 /usr/local/bin/apk-builder-entrypoint.sh /app/server.py

EXPOSE 8091

ENTRYPOINT ["/usr/local/bin/apk-builder-entrypoint.sh"]
CMD ["python3", "-u", "/app/server.py"]
