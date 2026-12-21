#!/bin/sh
set -eu

DB_NAME="${POSTGRES_DB:?POSTGRES_DB es obligatorio}"
ADMIN_USER="${POSTGRES_USER:?POSTGRES_USER es obligatorio}"
MIGRATOR_USER="${DB_MIGRATOR_USERNAME:?DB_MIGRATOR_USERNAME es obligatorio}"
MIGRATOR_PASS="${DB_MIGRATOR_PASSWORD:?DB_MIGRATOR_PASSWORD es obligatorio}"
RUNTIME_USER="${DB_USERNAME:?DB_USERNAME es obligatorio}"
RUNTIME_PASS="${DB_PASSWORD:?DB_PASSWORD es obligatorio}"

psql -v ON_ERROR_STOP=1 --username "$ADMIN_USER" --dbname "$DB_NAME" \
  -v db_name="$DB_NAME" \
  -v migrator_user="$MIGRATOR_USER" \
  -v migrator_pass="$MIGRATOR_PASS" \
  -v runtime_user="$RUNTIME_USER" \
  -v runtime_pass="$RUNTIME_PASS" <<'EOSQL'
SELECT format(
  'CREATE ROLE %I WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD %L',
  :'migrator_user',
  :'migrator_pass'
)
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'migrator_user')\gexec

SELECT format(
  'ALTER ROLE %I WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD %L',
  :'migrator_user',
  :'migrator_pass'
)
WHERE EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'migrator_user')\gexec

SELECT format(
  'CREATE ROLE %I WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS NOINHERIT PASSWORD %L',
  :'runtime_user',
  :'runtime_pass'
)
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'runtime_user')\gexec

SELECT format(
  'ALTER ROLE %I WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS NOINHERIT PASSWORD %L',
  :'runtime_user',
  :'runtime_pass'
)
WHERE EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'runtime_user')\gexec

SELECT format('ALTER DATABASE %I OWNER TO %I', :'db_name', :'migrator_user')\gexec
SELECT format('ALTER SCHEMA public OWNER TO %I', :'migrator_user')\gexec
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
SELECT format('REVOKE CREATE ON SCHEMA public FROM %I', :'runtime_user')\gexec
SELECT format('GRANT CONNECT ON DATABASE %I TO %I', :'db_name', :'migrator_user')\gexec
SELECT format('GRANT CONNECT ON DATABASE %I TO %I', :'db_name', :'runtime_user')\gexec
SELECT format('GRANT ALL ON SCHEMA public TO %I', :'migrator_user')\gexec
SELECT format('GRANT USAGE ON SCHEMA public TO %I', :'runtime_user')\gexec

SELECT format('ALTER TABLE public.%I OWNER TO %I', tablename, :'migrator_user')
FROM pg_tables
WHERE schemaname = 'public'\gexec

SELECT format('ALTER SEQUENCE public.%I OWNER TO %I', sequencename, :'migrator_user')
FROM pg_sequences
WHERE schemaname = 'public'\gexec

SELECT format('ALTER FUNCTION public.%I(%s) OWNER TO %I', p.proname, pg_get_function_identity_arguments(p.oid), :'migrator_user')
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public'\gexec

SELECT format('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO %I', :'runtime_user')\gexec
SELECT format('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO %I', :'runtime_user')\gexec
SELECT format('GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO %I', :'runtime_user')\gexec

SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO %I', :'migrator_user', :'runtime_user')\gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO %I', :'migrator_user', :'runtime_user')\gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT EXECUTE ON FUNCTIONS TO %I', :'migrator_user', :'runtime_user')\gexec
EOSQL
