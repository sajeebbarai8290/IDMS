# Integrated Disaster Management System (IDMS)
## Enterprise Deployment Guide & Infrastructure Architecture

| Document Information | Details |
| :--- | :--- |
| **Document Version** | 1.0.0-PROPOSED |
| **Target Infrastructure** | On-Premise Government Cloud (BCC National Data Center) / OCI Containers |
| **Container Runtime** | Docker Engine 26+ / Kubernetes 1.29+ / Docker Compose v2 |
| **Operating System** | Rocky Linux 9 / Ubuntu Server 22.04 LTS / Windows Server 2022 |

---

## 1. High-Availability Production Topology

The production architecture separates stateless compute nodes from stateful data stores with full redundancy:

```mermaid
flowchart TD
    subgraph EdgeTier["Edge & Load Balancing Tier"]
        DNS["National DNS (idms.modmr.gov.bd)"]
        Keepalived["Active/Passive Load Balancers (HAProxy / Nginx)"]
    end

    subgraph AppCluster["Stateless Application Cluster (Worker Nodes)"]
        LaravelApp1["Laravel API Node 1 (PHP-FPM 8.3)"]
        LaravelApp2["Laravel API Node 2 (PHP-FPM 8.3)"]
        QueueApp["Dedicated Horizon Queue Workers Node"]
        ReactCDN["Nginx Static Asset / React SPA Node"]
    end

    subgraph ServiceCluster["Identity & GIS Cluster"]
        KeycloakCluster["Keycloak HA Cluster (JGroups Infinispan)"]
        GeoServerCluster["GeoServer Clustered Nodes (Active/Active)"]
    end

    subgraph DataCluster["Stateful High-Availability Tier"]
        PGMaster[("PostgreSQL 16 + PostGIS (Primary RW)")]
        PGStandby[("PostgreSQL 16 + PostGIS (Hot Standby RO)")]
        RedisCluster[("Redis 7 Sentinel Cluster")]
        SharedStorage[("MinIO / Ceph Distributed Object Storage")]
    end

    DNS --> Keepalived
    Keepalived --> ReactCDN
    Keepalived --> LaravelApp1
    Keepalived --> LaravelApp2
    Keepalived --> KeycloakCluster
    Keepalived --> GeoServerCluster

    LaravelApp1 --> PGMaster
    LaravelApp2 --> PGMaster
    LaravelApp1 --> RedisCluster
    LaravelApp2 --> RedisCluster
    LaravelApp1 --> SharedStorage

    QueueApp --> PGMaster
    QueueApp --> RedisCluster

    GeoServerCluster --> PGStandby
    PGMaster -->|Streaming Replication| PGStandby
```

---

## 2. Local Development Environment Architecture (Docker Compose)

To ensure developer parity on Windows workstations (e.g. running under `C:\wamp64\www\IDMS`) while adhering strictly to PostgreSQL, PostGIS, Keycloak, and GeoServer standards:

### 2.1 Compose Service Manifest (`deployment/docker-compose.dev.yml`)
```yaml
version: '3.8'

services:
  postgres:
    image: postgis/postgis:16-3.4
    container_name: idms_postgres
    restart: always
    environment:
      POSTGRES_DB: idms_db
      POSTGRES_USER: idms_user
      POSTGRES_PASSWORD: idms_secret_password
    ports:
      - "5432:5432"
    volumes:
      - postgres_data:/var/lib/postgresql/data
      - ../database/init:/docker-entrypoint-initdb.d

  redis:
    image: redis:7.2-alpine
    container_name: idms_redis
    restart: always
    ports:
      - "6379:6379"
    volumes:
      - redis_data:/data

  keycloak:
    image: quay.io/keycloak/keycloak:24.0
    container_name: idms_keycloak
    command: start-dev
    environment:
      KEYCLOAK_ADMIN: admin
      KEYCLOAK_ADMIN_PASSWORD: admin_secret_password
      KC_DB: postgres
      KC_DB_URL: jdbc:postgresql://postgres:5432/idms_db
      KC_DB_USERNAME: idms_user
      KC_DB_PASSWORD: idms_secret_password
      KC_DB_SCHEMA: keycloak
    ports:
      - "8080:8080"
    depends_on:
      - postgres

  geoserver:
    image: kartoza/geoserver:2.25.0
    container_name: idms_geoserver
    restart: always
    environment:
      GEOSERVER_ADMIN_PASSWORD: geoserver_secret_password
      INITIAL_MEMORY: 1G
      MAXIMUM_MEMORY: 2G
    ports:
      - "8081:8080"
    volumes:
      - geoserver_data:/opt/geoserver/data_dir
    depends_on:
      - postgres

volumes:
  postgres_data:
  redis_data:
  geoserver_data:
```

---

## 3. Environment Variable Standards & Configuration

Strict configuration enforcement via `.env` files:
- `APP_ENV=production` / `APP_DEBUG=false`
- `DB_CONNECTION=pgsql`
- `DB_HOST=postgres`
- `DB_PORT=5432`
- `DB_DATABASE=idms_db`
- `DB_USERNAME=idms_app_user`
- `DB_PASSWORD=<STRONG_ROTATING_SECRET>`
- `KEYCLOAK_BASE_URL=https://auth.modmr.gov.bd`
- `KEYCLOAK_REALM=idms-gov-realm`
- `KEYCLOAK_CLIENT_ID=idms-backend-api`
- `GEOSERVER_URL=https://gis.modmr.gov.bd/geoserver`
- `NID_VERIFICATION_ADAPTER=mock` (in staging/dev) or `porichoy_live` (in production)
- `SMS_GATEWAY_ADAPTER=mock` (in dev) or `teletalk_live` (in production)
- `TRUSTED_PROXIES=127.0.0.1` (comma-separated Nginx/WAF ingress IPs or CIDRs; backend fails closed if omitted)
- `DB_SCHEMA=public,core,beneficiary,disaster,damage,logistics,distribution,project,volunteer,workflow,notification,document,audit,gis,analytics,ai`

---

## 4. Database Initialization & Migration Sequence

When provisioning new environments:
1. Initialize PostgreSQL database and enable extensions:
   ```sql
   CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
   CREATE EXTENSION IF NOT EXISTS "postgis";
   CREATE EXTENSION IF NOT EXISTS "pgcrypto";
   ```
2. Create dedicated schemas across all 17 domain modules and GIS/Analytics/AI layers (`core`, `beneficiary`, `disaster`, `damage`, `logistics`, `distribution`, `project`, `volunteer`, `workflow`, `notification`, `document`, `audit`, `gis`, `analytics`, `ai`).
3. Run Laravel migrations sequentially (`php artisan migrate`) and seed base Bangladesh Administrative Boundaries (`Division`, `District`, `Upazila`, `Union`) plus RBAC role matrices.

---

## 5. Hardened Reverse Proxy & Automated BCDR Procedures

- **Reverse Proxy ([deployment/nginx/idms.conf](file:///c:/wamp64/www/IDMS/deployment/nginx/idms.conf)):** Production configuration enforces HTTP -> HTTPS redirect, TLS 1.2/1.3, HSTS/CSP/`X-Frame-Options: DENY`/`X-Content-Type-Options: nosniff`, Nginx rate-limit zones (`idms_api`, `idms_auth`), static Vite bundle serving (`frontend/dist`), and direct `403` blocking of `/geoserver/` so all spatial requests route through Laravel's authenticated GeoServer proxy.
- **CORS ([backend/config/cors.php](file:///c:/wamp64/www/IDMS/backend/config/cors.php)):** Restricts methods and headers explicitly, limits localhost origins strictly to `APP_ENV=local`, and permits only `https://*.modmr.gov.bd`.
- **PostgreSQL Backup & Isolated Verification ([database/backups/](file:///c:/wamp64/www/IDMS/database/backups/README.md)):**
  - `backup_idms.ps1` / `backup_idms.sh`: Creates compressed `pg_dump -Fc` archives with `.sha256` checksums, `.manifest.json` metadata, offsite replication, and retention pruning.
  - `restore_idms.ps1` / `restore_idms.sh`: Validates SHA-256 checksums before restore and requires `-ConfirmProductionRestore` / `--confirm-production` to touch `idms_db`.
  - `verify_backup_restore.ps1` / `verify_backup_restore.sh`: Restores archives into an isolated ephemeral database, verifies all 15 schemas, PostGIS, row counts, and `trg_prevent_audit_log_mutation`, then cleans up automatically.
