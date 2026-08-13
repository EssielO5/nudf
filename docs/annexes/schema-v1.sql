-- =============================================================================
-- Annexe 1 — schema-v1.sql
-- Schéma relationnel de Nùdutin v1 — 12 tables + PostGIS
-- Référencé par : DECISIONS/ADR-004-architecture-donnees.md
-- Statut       : ARCHIVE (2026-08-13) — voir note ci-dessous
-- Date         : 2026-07-28 (création) · 2026-08-13 (passage en archive)
-- Auteur       : Joker
-- =============================================================================
-- >>> STATUT : ARCHIVE (2026-08-13) <<<
-- Ce fichier est conservé comme SNAPSHOT DE RÉFÉRENCE pour ADR-004.
-- Il n'est PLUS exécuté automatiquement (l'auto-chargement via
-- /docker-entrypoint-initdb.d/ est désactivé dans docker-compose.yml).
--
-- SOURCE DE VÉRITÉ APPLICATIVE :
--   apps/api/database/migrations/2026_08_11_000001_extend_users_table.php
--   apps/api/database/migrations/2026_08_11_000002_create_restaurants_table.php
--   apps/api/database/migrations/2026_08_11_000003_create_categories_table.php
--   apps/api/database/migrations/2026_08_11_000004_create_dishes_table.php
--   apps/api/database/migrations/2026_08_11_000005_create_orders_table.php
--   apps/api/database/migrations/2026_08_11_000006_create_order_items_table.php
--   apps/api/database/migrations/2026_08_11_000007_create_reviews_table.php
--   apps/api/database/migrations/2026_08_11_000008_create_favorites_table.php
--   apps/api/database/migrations/2026_08_11_000009_create_conversations_table.php
--   apps/api/database/migrations/2026_08_11_000010_create_messages_table.php
--   apps/api/database/migrations/2026_08_11_000011_create_subscriptions_table.php
--   apps/api/database/migrations/2026_08_11_000012_create_payment_gateways_table.php
--   apps/api/database/migrations/2026_08_11_000013_create_updated_at_trigger.php
--
-- En cas de divergence, les migrations Laravel priment (elles sont
-- testées au boot de l'application, contrairement à ce fichier).
-- Toute modification du schéma DOIT passer par une nouvelle migration.
-- =============================================================================
-- Conventions :
--   * Toutes les tables portent id BIGSERIAL PK, created_at, updated_at.
--   * Soft delete : deleted_at TIMESTAMP NULL sur toutes les tables métier.
--   * Monnaie en centimes XOF (INTEGER) — jamais FLOAT.
--   * country par défaut 'BJ', currency par défaut 'XOF'.
--   * Géoloc : geography(Point, 4326) — WGS84, index GiST.
--   * Aucune table de tracking utilisateur (cf. ADR-002 RGPD).
-- =============================================================================

BEGIN;

-- ----- Extensions -----
CREATE EXTENSION IF NOT EXISTS postgis;       -- PostGIS pour la géoloc
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";    -- UUID si besoin futur
CREATE EXTENSION IF NOT EXISTS pgcrypto;       -- gen_random_uuid() si besoin

-- ----- Types ENUM -----
DO $$ BEGIN
    CREATE TYPE user_role AS ENUM ('client', 'restaurant', 'admin');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE price_range AS ENUM ('1','2','3','4');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE order_status AS ENUM (
        'pending', 'confirmed', 'preparing', 'ready', 'delivered', 'cancelled'
    );
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE payment_status AS ENUM (
        'pending', 'authorized', 'captured', 'failed', 'refunded'
    );
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE sender_type AS ENUM ('client', 'restaurant');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE subscription_plan AS ENUM ('essentiel', 'pro', 'elite');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE gateway_provider AS ENUM ('fedapay');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    CREATE TYPE gateway_mode AS ENUM ('sandbox', 'live');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- =============================================================================
-- Table: users
-- =============================================================================
CREATE TABLE users (
    id                BIGSERIAL PRIMARY KEY,
    name              VARCHAR(120)  NOT NULL,
    email             VARCHAR(180)  NOT NULL UNIQUE,
    phone             VARCHAR(20),
    password          VARCHAR(255)  NOT NULL,                       -- hash Argon2id (cf. ADR-007a)
    role              user_role     NOT NULL DEFAULT 'client',
    email_verified_at TIMESTAMP,
    phone_verified_at TIMESTAMP,
    remember_token    VARCHAR(100),
    created_at        TIMESTAMP     NOT NULL DEFAULT NOW(),
    updated_at        TIMESTAMP     NOT NULL DEFAULT NOW(),
    deleted_at        TIMESTAMP
);
CREATE INDEX idx_users_role          ON users(role)        WHERE deleted_at IS NULL;
CREATE INDEX idx_users_email_verified ON users(email_verified_at) WHERE email_verified_at IS NOT NULL;

-- =============================================================================
-- Table: restaurants
-- =============================================================================
CREATE TABLE restaurants (
    id                BIGSERIAL PRIMARY KEY,
    owner_id          BIGINT         NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    name              VARCHAR(180)   NOT NULL,
    slug              VARCHAR(200)   NOT NULL UNIQUE,
    description       TEXT,
    phone             VARCHAR(20),
    email             VARCHAR(180),
    address           VARCHAR(255),
    city              VARCHAR(120),
    country           CHAR(2)        NOT NULL DEFAULT 'BJ',
    location          geography(Point, 4326),                       -- PostGIS
    cuisine_type      VARCHAR(80),                                  -- libre v1 (cf. T-008)
    price_range       price_range,
    cover_image       VARCHAR(500),                                 -- URL Cloudinary
    logo              VARCHAR(500),                                 -- URL Cloudinary
    opening_hours     JSONB          NOT NULL DEFAULT '{}'::jsonb,  -- { "lundi": {"open":"11:00","close":"23:00"} }
    is_verified       BOOLEAN        NOT NULL DEFAULT FALSE,
    is_active         BOOLEAN        NOT NULL DEFAULT TRUE,
    subscription_plan subscription_plan,
    rating_average    NUMERIC(3,2)   NOT NULL DEFAULT 0.00,
    rating_count      INTEGER        NOT NULL DEFAULT 0,
    created_at        TIMESTAMP      NOT NULL DEFAULT NOW(),
    updated_at        TIMESTAMP      NOT NULL DEFAULT NOW(),
    deleted_at        TIMESTAMP
);
CREATE INDEX idx_restaurants_owner     ON restaurants(owner_id) WHERE deleted_at IS NULL;
CREATE INDEX idx_restaurants_city      ON restaurants(city)     WHERE deleted_at IS NULL;
CREATE INDEX idx_restaurants_active    ON restaurants(is_active, is_verified) WHERE deleted_at IS NULL;
CREATE INDEX idx_restaurants_location  ON restaurants USING GIST(location);
CREATE INDEX idx_restaurants_cuisine   ON restaurants(cuisine_type) WHERE deleted_at IS NULL;

-- =============================================================================
-- Table: categories (par restaurant)
-- =============================================================================
CREATE TABLE categories (
    id            BIGSERIAL PRIMARY KEY,
    restaurant_id BIGINT       NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    name          VARCHAR(120) NOT NULL,
    description   TEXT,
    display_order INTEGER      NOT NULL DEFAULT 0,
    created_at    TIMESTAMP    NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMP    NOT NULL DEFAULT NOW(),
    deleted_at    TIMESTAMP,
    UNIQUE (restaurant_id, name)
);
CREATE INDEX idx_categories_restaurant ON categories(restaurant_id, display_order) WHERE deleted_at IS NULL;

-- =============================================================================
-- Table: dishes (plats)
-- =============================================================================
CREATE TABLE dishes (
    id               BIGSERIAL PRIMARY KEY,
    restaurant_id    BIGINT       NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    category_id      BIGINT       REFERENCES categories(id) ON DELETE SET NULL,
    name             VARCHAR(180) NOT NULL,
    description      TEXT,
    price            INTEGER      NOT NULL,                        -- centimes XOF
    image            VARCHAR(500),                                 -- URL Cloudinary
    ingredients      JSONB        NOT NULL DEFAULT '[]'::jsonb,    -- string[]
    allergens        JSONB        NOT NULL DEFAULT '[]'::jsonb,    -- string[] (codes standardisés)
    is_available     BOOLEAN      NOT NULL DEFAULT TRUE,
    is_featured      BOOLEAN      NOT NULL DEFAULT FALSE,
    preparation_time INTEGER,                                      -- minutes
    created_at       TIMESTAMP    NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMP    NOT NULL DEFAULT NOW(),
    deleted_at       TIMESTAMP,
    CONSTRAINT chk_dishes_price_positive CHECK (price >= 0)
);
CREATE INDEX idx_dishes_restaurant ON dishes(restaurant_id)  WHERE deleted_at IS NULL;
CREATE INDEX idx_dishes_category   ON dishes(category_id)    WHERE deleted_at IS NULL;
CREATE INDEX idx_dishes_featured   ON dishes(is_featured)    WHERE is_featured = TRUE AND deleted_at IS NULL;
CREATE INDEX idx_dishes_available  ON dishes(is_available)   WHERE is_available = TRUE AND deleted_at IS NULL;

-- =============================================================================
-- Table: orders
-- =============================================================================
CREATE TABLE orders (
    id               BIGSERIAL PRIMARY KEY,
    reference        VARCHAR(40)   NOT NULL UNIQUE,                -- ex. "NDT-2026-000123"
    client_id        BIGINT        NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    restaurant_id    BIGINT        NOT NULL REFERENCES restaurants(id) ON DELETE RESTRICT,
    status           order_status  NOT NULL DEFAULT 'pending',
    subtotal         INTEGER       NOT NULL,                       -- centimes XOF
    delivery_fee     INTEGER       NOT NULL DEFAULT 0,
    total            INTEGER       NOT NULL,                       -- subtotal + delivery_fee
    currency         CHAR(3)       NOT NULL DEFAULT 'XOF',
    payment_method   VARCHAR(40),
    payment_status   payment_status NOT NULL DEFAULT 'pending',
    payment_id       VARCHAR(120),                                 -- id FedaPay
    delivery_address VARCHAR(255)  NOT NULL,
    delivery_phone   VARCHAR(20)   NOT NULL,
    delivery_notes   TEXT,
    confirmed_at     TIMESTAMP,
    prepared_at      TIMESTAMP,
    delivered_at     TIMESTAMP,
    cancelled_at     TIMESTAMP,
    created_at       TIMESTAMP     NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMP     NOT NULL DEFAULT NOW(),
    deleted_at       TIMESTAMP,
    CONSTRAINT chk_orders_totals_positive CHECK (subtotal >= 0 AND total >= 0)
);
CREATE INDEX idx_orders_client      ON orders(client_id, created_at DESC)     WHERE deleted_at IS NULL;
CREATE INDEX idx_orders_restaurant  ON orders(restaurant_id, created_at DESC) WHERE deleted_at IS NULL;
CREATE INDEX idx_orders_status      ON orders(status, created_at DESC)        WHERE deleted_at IS NULL;
CREATE INDEX idx_orders_reference   ON orders(reference);
CREATE INDEX idx_orders_payment     ON orders(payment_id) WHERE payment_id IS NOT NULL;

-- =============================================================================
-- Table: order_items (lignes de commande)
-- =============================================================================
CREATE TABLE order_items (
    id                   BIGSERIAL PRIMARY KEY,
    order_id             BIGINT      NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    dish_id              BIGINT      NOT NULL REFERENCES dishes(id) ON DELETE RESTRICT,
    quantity             INTEGER     NOT NULL,
    unit_price           INTEGER     NOT NULL,                     -- prix figé au moment de la commande (centimes)
    total_price          INTEGER     NOT NULL,                     -- quantity * unit_price (centimes)
    special_instructions TEXT,
    created_at           TIMESTAMP   NOT NULL DEFAULT NOW(),
    updated_at           TIMESTAMP   NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_orderitems_qty_positive  CHECK (quantity > 0),
    CONSTRAINT chk_orderitems_price_positive CHECK (unit_price >= 0 AND total_price >= 0)
);
CREATE INDEX idx_orderitems_order ON order_items(order_id);
CREATE INDEX idx_orderitems_dish  ON order_items(dish_id);

-- =============================================================================
-- Table: reviews (1 max par commande)
-- =============================================================================
CREATE TABLE reviews (
    id                     BIGSERIAL PRIMARY KEY,
    order_id               BIGINT      NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,
    client_id              BIGINT      NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    restaurant_id          BIGINT      NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    rating                 SMALLINT    NOT NULL,
    comment                TEXT,
    response_from_restaurant TEXT,
    is_verified            BOOLEAN     NOT NULL DEFAULT FALSE,
    created_at             TIMESTAMP   NOT NULL DEFAULT NOW(),
    updated_at             TIMESTAMP   NOT NULL DEFAULT NOW(),
    deleted_at             TIMESTAMP,
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
);
CREATE INDEX idx_reviews_restaurant ON reviews(restaurant_id, created_at DESC) WHERE deleted_at IS NULL;
CREATE INDEX idx_reviews_client     ON reviews(client_id, created_at DESC)     WHERE deleted_at IS NULL;

-- =============================================================================
-- Table: favorites
-- =============================================================================
CREATE TABLE favorites (
    id            BIGSERIAL PRIMARY KEY,
    client_id     BIGINT    NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    restaurant_id BIGINT    NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    created_at    TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (client_id, restaurant_id)
);
CREATE INDEX idx_favorites_client ON favorites(client_id);

-- =============================================================================
-- Table: conversations
-- =============================================================================
CREATE TABLE conversations (
    id              BIGSERIAL PRIMARY KEY,
    client_id       BIGINT    NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    restaurant_id   BIGINT    NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    last_message_at TIMESTAMP,
    created_at      TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP,
    UNIQUE (client_id, restaurant_id)
);
CREATE INDEX idx_conversations_client     ON conversations(client_id, last_message_at DESC NULLS LAST)     WHERE deleted_at IS NULL;
CREATE INDEX idx_conversations_restaurant ON conversations(restaurant_id, last_message_at DESC NULLS LAST) WHERE deleted_at IS NULL;

-- =============================================================================
-- Table: messages
-- =============================================================================
CREATE TABLE messages (
    id              BIGSERIAL PRIMARY KEY,
    conversation_id BIGINT      NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    sender_id       BIGINT      NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    sender_type     sender_type NOT NULL,
    content         TEXT        NOT NULL,
    is_read         BOOLEAN     NOT NULL DEFAULT FALSE,
    read_at         TIMESTAMP,
    created_at      TIMESTAMP   NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_messages_content_not_empty CHECK (length(content) > 0)
);
CREATE INDEX idx_messages_conversation ON messages(conversation_id, created_at DESC);
CREATE INDEX idx_messages_unread       ON messages(conversation_id, is_read) WHERE is_read = FALSE;

-- =============================================================================
-- Table: subscriptions
-- =============================================================================
CREATE TABLE subscriptions (
    id            BIGSERIAL PRIMARY KEY,
    restaurant_id BIGINT           NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    plan          subscription_plan NOT NULL,
    starts_at     TIMESTAMP        NOT NULL,
    ends_at       TIMESTAMP        NOT NULL,
    is_active     BOOLEAN          NOT NULL DEFAULT TRUE,
    payment_id    VARCHAR(120),
    created_at    TIMESTAMP        NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMP        NOT NULL DEFAULT NOW(),
    deleted_at    TIMESTAMP,
    CONSTRAINT chk_subscriptions_period CHECK (ends_at > starts_at)
);
CREATE INDEX idx_subscriptions_restaurant ON subscriptions(restaurant_id, is_active) WHERE deleted_at IS NULL;
CREATE INDEX idx_subscriptions_period     ON subscriptions(ends_at) WHERE is_active = TRUE AND deleted_at IS NULL;

-- =============================================================================
-- Table: payment_gateways
-- =============================================================================
CREATE TABLE payment_gateways (
    id            BIGSERIAL PRIMARY KEY,
    restaurant_id BIGINT          NOT NULL REFERENCES restaurants(id) ON DELETE CASCADE,
    provider      gateway_provider NOT NULL DEFAULT 'fedapay',
    public_key    VARCHAR(255)    NOT NULL,
    secret_key    VARCHAR(255)    NOT NULL,
    mode          gateway_mode    NOT NULL DEFAULT 'sandbox',
    is_active     BOOLEAN         NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMP       NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMP       NOT NULL DEFAULT NOW(),
    UNIQUE (restaurant_id, provider)
);
CREATE INDEX idx_payment_gateways_restaurant ON payment_gateways(restaurant_id, is_active) WHERE is_active = TRUE;

-- =============================================================================
-- Triggers : updated_at automatique
-- =============================================================================
CREATE OR REPLACE FUNCTION set_updated_at() RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DO $$
DECLARE t TEXT;
BEGIN
    FOR t IN SELECT unnest(ARRAY[
        'users','restaurants','categories','dishes','orders',
        'order_items','reviews','conversations','subscriptions','payment_gateways'
    ]) LOOP
        EXECUTE format(
            'CREATE TRIGGER trg_%I_updated_at BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION set_updated_at();',
            t, t
        );
    END LOOP;
END $$;

COMMIT;

-- =============================================================================
-- Notes d'implémentation (rappels contractuels)
-- =============================================================================
-- 1. Les migrations Laravel (database/migrations/) doivent refléter EXACTEMENT
--    ce schéma, dans le même ordre. Aucune colonne ajoutée sans ADR.
-- 2. La suppression de compte (cf. ADR-002 + ADR-007 §13) se fait via une
--    procédure stockée ou un service Laravel dédié :
--      - users : name, email, phone → NULL ; email = 'deleted-{id}@anonymized.local'
--      - favorites, conversations, messages : suppression effective (CASCADE)
--      - orders, reviews, subscriptions : CONSERVÉS pour obligations comptables ;
--        user_id reste pour traçabilité.
-- 3. Aucun trigger ne doit JAMAIS logger le contenu de `messages.content` ou
--    des colonnes PII (cf. ADR-007 Sentry PII).
-- 4. opening_hours : validation applicative (Zod côté front, Form Request côté back).
-- 5. ingredients / allergens : string[] — codes simples ; extension multilingue v2.
-- =============================================================================
