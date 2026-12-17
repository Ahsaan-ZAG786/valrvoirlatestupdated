-- Run inside valevoir as its owner before Laravel migrations.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO vale_web;
ALTER DEFAULT PRIVILEGES FOR ROLE vale_migrate IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO vale_web;
ALTER DEFAULT PRIVILEGES FOR ROLE vale_migrate IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO vale_web;
