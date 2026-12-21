FROM postgres:16-alpine

COPY init-roles.sh /docker-entrypoint-initdb.d/01-init-roles.sh
RUN chmod 0755 /docker-entrypoint-initdb.d/01-init-roles.sh
