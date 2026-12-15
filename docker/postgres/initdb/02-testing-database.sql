-- A separate database for `composer test:pgsql`, so the test suite (which
-- empties the database it runs on) never touches your development data.
-- Runs once, after 01-app-role.sql, on an empty data volume.
CREATE DATABASE omnibill_testing;

\connect omnibill_testing

-- Schema rights and default privileges belong to one database, so the
-- logins get the same rights here as in the main database.
GRANT USAGE, CREATE ON SCHEMA public TO omnibill_system;
GRANT USAGE ON SCHEMA public TO omnibill_app;

ALTER DEFAULT PRIVILEGES FOR ROLE omnibill_system IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO omnibill_app;
ALTER DEFAULT PRIVILEGES FOR ROLE omnibill_system IN SCHEMA public
    GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO omnibill_app;
