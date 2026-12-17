-- Run once as the cluster administrator on a dedicated PostgreSQL 16+ host.
-- No passwords in this file: configure SCRAM credentials separately.
CREATE ROLE vale_migrate LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
CREATE ROLE vale_web LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
CREATE DATABASE valevoir OWNER vale_migrate;
REVOKE ALL ON DATABASE valevoir FROM PUBLIC;
GRANT CONNECT ON DATABASE valevoir TO vale_web;
