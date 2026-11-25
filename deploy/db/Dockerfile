# Bukla PostgreSQL (Faz 9): postgres 17 + pgBackRest. Nightly full backup and continuous WAL archive,
# configured entirely by PGBACKREST_* environment variables (deploy/db/compose.yml).
FROM postgres:17-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends pgbackrest \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /var/lib/pgbackrest /var/log/pgbackrest /tmp/pgbackrest \
    && chown postgres:postgres /var/lib/pgbackrest /var/log/pgbackrest /tmp/pgbackrest

COPY initdb/ /docker-entrypoint-initdb.d/
COPY bin/ /usr/local/bin/
RUN chmod 755 /usr/local/bin/bukla-backup /usr/local/bin/bukla-restore-test

# The settings production runs with live in the image, so CI tests exactly these (compose sets no command).
# archive_timeout: a quiet server still ships its WAL within a minute (at most ~1 min of writes lost with the server).
CMD ["postgres", "-c", "wal_level=replica", "-c", "archive_mode=on", "-c", "archive_command=pgbackrest --stanza=bukla archive-push %p", "-c", "archive_timeout=60", "-c", "max_wal_size=2GB"]
