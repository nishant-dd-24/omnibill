-- Runs once, when the pgsql container starts with an empty data volume.
--
-- The image's own login (POSTGRES_USER, "omnibill") is a superuser. OmniBill
-- never connects with it; it is only used here to create the two logins the
-- app does use:
--
--   omnibill_system  the system login (DB_SYSTEM_USERNAME). It owns the
--                    tables, runs migrations and does work that must see
--                    every tenant. It skips the tenant rules (BYPASSRLS) but
--                    is not a superuser.
--   omnibill_app     the app's login (DB_USERNAME). It can only read and
--                    write rows, and the tenant rules (row level security)
--                    always apply to it.
CREATE ROLE omnibill_system LOGIN PASSWORD 'secret' NOSUPERUSER BYPASSRLS;
CREATE ROLE omnibill_app LOGIN PASSWORD 'secret' NOSUPERUSER NOBYPASSRLS;

-- Since PostgreSQL 15 only the database owner may create tables in the
-- public schema, so the system login gets that right explicitly.
GRANT USAGE, CREATE ON SCHEMA public TO omnibill_system;
GRANT USAGE ON SCHEMA public TO omnibill_app;

-- Tables and sequences that the system login creates are usable by the app.
ALTER DEFAULT PRIVILEGES FOR ROLE omnibill_system IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO omnibill_app;
ALTER DEFAULT PRIVILEGES FOR ROLE omnibill_system IN SCHEMA public
    GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO omnibill_app;

-- Lets the test suite run requests as the app's role (DB_TEST_APP_ROLE).
GRANT omnibill_app TO omnibill_system;
