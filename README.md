# Siigo Invoice Microservice

Microservicio Laravel para generación automática de facturas en Siigo
cuando se crean certificados de trayectos en la aplicación ADS.

## Stack

- **PHP 8.2+** con Nginx + PHP-FPM
- **MariaDB 10.11+** — cola de facturas y caché de token
- **Cron** — scheduler cada 30 segundos
- Sin Docker. Sin Redis.

## Estructura del Proyecto

```
siigo-invoice-microservice/
├── app/
│   ├── Console/Commands/ProcessInvoices.php   # Comando del scheduler
│   ├── Console/Kernel.php                      # Registro del schedule
│   ├── Exceptions/Handler.php
│   ├── Http/
│   │   ├── Controllers/InvoiceController.php   # 6 endpoints de facturas
│   │   ├── Controllers/MonitorController.php   # 5 endpoints de monitoreo
│   │   ├── Kernel.php
│   │   └── Middleware/ApiKeyMiddleware.php      # Seguridad Key + IP
│   ├── Providers/AppServiceProvider.php
│   └── Services/
│       ├── SiigoAuthService.php                # Token en MariaDB (sin Redis)
│       ├── SiigoHttpClient.php                 # Cliente HTTP con retry
│       ├── CustomerService.php                 # Lookup-or-create clientes
│       ├── InvoiceService.php                  # Creación de facturas
│       ├── CertificateProcessingService.php    # Procesamiento por lotes
│       └── MonitorService.php                  # Datos del dashboard
├── config/
│   ├── siigo.php                               # Config de la API Siigo
│   ├── database.php, cache.php, logging.php ...
├── database/migrations/
│   ├── ..._create_invoice_queue_table.php
│   └── ..._create_siigo_token_cache_table.php  # Reemplaza Redis
├── routes/api.php
├── artisan
└── public/index.php
```

## Tablas de Base de Datos

### invoice_queue
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Auto-incremental |
| policy_id | varchar | ID de la póliza en ADS |
| status | enum | pending / processing / success / failed |
| siigo_invoice_id | varchar | UUID de Siigo (al completar) |
| retry_count | int | Intentos realizados (máx 3) |
| last_error | text | Último mensaje de error |
| customer_data | json | Datos del cliente |
| items_data | json | Ítems de la factura |
| processed_at | timestamp | Cuándo se procesó |

### siigo_token_cache
| Campo | Tipo | Descripción |
|---|---|---|
| key | varchar PK | 'siigo_access_token' |
| value | text | El access_token |
| expires_at | timestamp | Expiración del token |

## Endpoints API

| Método | URL | Descripción |
|---|---|---|
| POST | /api/invoices/queue | Encola un certificado |
| GET | /api/invoices/queue/{id} | Estado de un certificado |
| POST | /api/invoices/retry/{id} | Reintenta uno fallido |
| GET | /api/invoices/siigo/{uuid} | Consulta factura en Siigo |
| POST | /api/invoices/{uuid}/credit-note | Crea nota de crédito |
| POST | /api/invoices/{uuid}/resend | Reenvía por email |
| GET | /api/monitor/summary | Resumen de estados |
| GET | /api/monitor/activity | Actividad reciente |
| GET | /api/monitor/issues | Novedades y errores |
| GET | /api/monitor/metrics?period= | Métricas por período |
| GET | /health | Health check (sin auth) |

Todos los endpoints excepto `/health` requieren el header:
```
X-Microservice-Key: {MICROSERVICE_API_KEY del .env}
```

## Autenticación con Siigo

El token se solicita automáticamente y se guarda en la tabla
`siigo_token_cache` de MariaDB con TTL de 55 minutos.
No se requiere Redis ni ningún servicio externo de caché.
