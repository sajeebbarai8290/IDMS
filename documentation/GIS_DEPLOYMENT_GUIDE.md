# IDMS GIS Deployment & Operations Guide

## 1. Prerequisites
- Docker & Docker Compose (`postgis/postgis:16-3.4`, `docker.osgeo.org/geoserver:2.25.3`, `redis:7`)
- PHP 8.2+ with `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`
- Node.js 20+ for React + OpenLayers build

## 2. Infrastructure & GeoServer Startup
Configure strong credentials in `.env` (never use defaults in staging/production):
```env
GEOSERVER_URL=http://localhost:8090/geoserver
GEOSERVER_WORKSPACE=idms
GEOSERVER_DATASTORE=idms_postgis
GEOSERVER_ADMIN_USER=admin
GEOSERVER_ADMIN_PASSWORD=<strong-password>
```
Start containers:
```bash
cd deployment/docker
docker compose up -d postgres redis geoserver
```

## 3. Database Migrations & Seeders
```bash
cd backend
php artisan migrate
php artisan db:seed --class=UserManagementSeeder
php artisan db:seed --class=GisSeeder
```

## 4. GeoServer Provisioning & Nginx Reverse Proxy
Run the automated provisioning script to create the `idms` workspace, `idms_postgis` datastore, `ROLE_IDMS_API_PROXY`, 6 SLD styles, 7 OGC layers (zero PII), and 2 Layer Groups:
```powershell
cd deployment/geoserver
./provision_geoserver.ps1 -DbHost postgres -DbPort 5432
```
Or on Linux:
```bash
chmod +x deployment/geoserver/provision_geoserver.sh
./deployment/geoserver/provision_geoserver.sh
```
Production deployments route `/geoserver/` through `deployment/nginx/idms.conf` to port `8090`.

## 5. Official Boundary Dataset Import & Frontend Build
```bash
cd backend
php artisan gis:import-boundaries /path/to/official_bd_boundaries.geojson

cd ../frontend
npm run lint
npm run build
```
