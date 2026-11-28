# Hotelito: Stack técnico

## Backend
- **Laravel 13** con PHP moderno.
- Tipado estricto: `declare(strict_types=1);` en todos los archivos PHP nuevos, tipos de parámetros, retornos y propiedades siempre declarados.
- Enums nativos de PHP para estados (por ejemplo, estado de habitación o de reservación).

## Frontend
- **Inertia.js + Vue 3**, usando estrictamente **Composition API con `<script setup>`**. No usar Options API.
- Las páginas viven como componentes de Inertia y reciben los datos del servidor por props.

## UI
- **Vuetify 4** es la librería principal de componentes.
- **No instalar Tailwind ni otros frameworks CSS** que entren en conflicto con Vuetify. Si ya existe alguno en el proyecto base, se retira.
- El tema (colores terracota, bugambilia, turquesa) se configura en Vuetify, no con CSS suelto.
- Los textos de la interfaz están en español de México; el código está en inglés (ver `product.md`).

## Estado
- **Pinia** se usa **únicamente** para estado local de interfaz: modales, notificaciones/snackbars, filtros temporales y estado del sidebar.
- Los datos del servidor se manejan **exclusivamente** con props de Inertia (y `router`/`useForm` para mutaciones). Nunca se duplican en stores de Pinia.

## Base de datos
- **Una sola base de datos compartida** (MySQL o PostgreSQL) para toda la arquitectura multi-tenant.
- Las reglas de aislamiento están en `structure.md`.

## Entorno local
- Apache sirviendo el proyecto en **`https://hotelito.test`** (con HTTPS local).
- Configurar `APP_URL=https://hotelito.test`.
- Vite en modo desarrollo debe funcionar con ese host y certificado.
