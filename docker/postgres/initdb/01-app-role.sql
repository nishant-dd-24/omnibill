-- Runs once, when the pgsql container starts with an empty data volume.
--
-- OmniBill uses two database logins:
--   omnibill      the system login (DB_SYSTEM_USERNAME). It owns the tables,
--                 runs migrations and does work that must see every tenant.
--                 In this local container it is the superuser the image
--                 creates; in production use a role with BYPASSRLS that is
--                 not a superuser.
--   omnibill_app  the app's login (DB_USERNAME). It can only read and write
--                 rows, and the tenant rules (row level security) always
--                 apply to it.
CREATE ROLE omnibill_app LOGIN PASSWORD 'secret' NOSUPERUSER NOBYPASSRLS;

-- Tables and sequences that the system login creates are usable by the app.
ALTER DEFAULT PRIVILEGES FOR ROLE omnibill IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO omnibill_app;
ALTER DEFAULT PRIVILEGES FOR ROLE omnibill IN SCHEMA public
    GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO omnibill_app;

-- Lets the test suite run requests as the app's role (DB_TEST_APP_ROLE).
GRANT omnibill_app TO omnibill;
