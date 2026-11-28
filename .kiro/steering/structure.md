# Hotelito: Estructura y convenciones

## Aislamiento multi-tenant (regla crítica)
- El tenant principal es el modelo `Hotel` (tabla `hotels`).
- Toda tabla de negocio que pertenezca a un hotel **debe** incluir la columna `hotel_id` con clave foránea (hacia `hotels.id`) e índice.
- Todo modelo de negocio **debe** usar el trait reutilizable `BelongsToHotel`, que:
  - Aplica un **Global Scope** automático que filtra por el `hotel_id` del usuario autenticado.
  - Asigna `hotel_id` automáticamente al crear registros (evento `creating`).
- **Nunca** confiar en un `hotel_id` enviado desde el frontend. Siempre se obtiene de la sesión o del usuario autenticado en el backend. `hotel_id` no va en `$fillable`, ni en reglas de validación de entrada, ni en props editables.
- El tenant se resuelve por la sesión del usuario autenticado. No se usan subdominios.
- Quitar el Global Scope (`withoutGlobalScopes()`) solo se permite en código de administración de plataforma explícito, nunca en flujos del panel del hotel.
- Las reglas de validación que usan `exists` o `unique` sobre tablas de negocio deben acotarse al hotel actual.
- Todo modelo y toda ruta de negocio nuevos deben tener pruebas que verifiquen que un hotel no puede ver ni modificar datos de otro.

## Convenciones de código
- **Controladores delgados**: reciben la petición, delegan y devuelven una respuesta de Inertia o una redirección.
- Validación en clases `FormRequest`. No validar dentro del controlador.
- La lógica de negocio compleja va en clases `Action` (una operación, un método `handle`/`execute`) o `Service` (varias operaciones relacionadas).
- Todo el código, los nombres y los comentarios van en inglés. La interfaz va en español de México (ver `product.md`).

## Rutas
- `/` es para el landing público y la autenticación (inicio de sesión, registro, recuperación de contraseña).
- Todas las rutas protegidas del panel administrativo del hotel se agrupan bajo el prefijo **`/app`**, con middleware de autenticación y de pertenencia a un hotel. Ejemplo: `/app/rooms`, `/app/reservations`.
- Los nombres de ruta usan el prefijo `app.` (por ejemplo, `app.rooms.index`).

## Organización sugerida
```
app/
  Actions/<Domain>/        # Una operación de negocio por clase
  Services/                # Lógica que agrupa varias operaciones
  Enums/
  Http/
    Controllers/App/       # Controladores del panel (/app)
    Requests/App/          # FormRequests
    Middleware/
  Models/
    Concerns/BelongsToHotel.php
    Scopes/HotelScope.php
resources/js/
  Pages/                   # Páginas de Inertia (Auth/, Public/, App/)
  Layouts/
  Components/
  Stores/                  # Pinia: solo estado de interfaz
  plugins/vuetify.js       # Tema y configuración de Vuetify
lang/es_MX/                # Textos de la interfaz
```
