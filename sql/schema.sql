-- Tomas Oppus MDRRMO Emergency Reporting System
-- PostgreSQL / PostGIS Schema Setup

CREATE EXTENSION IF NOT EXISTS postgis;

CREATE TABLE IF NOT EXISTS public.emergency_incidents (
    incident_id SERIAL PRIMARY KEY,
    emergency_type VARCHAR(64) NOT NULL,
    description TEXT NOT NULL,
    persons_affected INTEGER NOT NULL DEFAULT 0,
    latitude DOUBLE PRECISION NOT NULL,
    longitude DOUBLE PRECISION NOT NULL,
    gps_accuracy DOUBLE PRECISION NULL,
    geom geometry(Point, 4326) NOT NULL,
    photo_path TEXT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'reported',
    reported_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE public.emergency_incidents
    ADD COLUMN IF NOT EXISTS photo_path TEXT NULL;
