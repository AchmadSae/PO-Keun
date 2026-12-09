-- Runs once when the postgres volume is first created.
-- The application role may create tenant databases (CREATEDB) but is not a superuser (PRD §9.1 least privilege).
CREATE ROLE pos_app LOGIN CREATEDB PASSWORD 'pos_app_secret';
CREATE DATABASE pos_central OWNER pos_app;
CREATE DATABASE pos_central_test OWNER pos_app;
