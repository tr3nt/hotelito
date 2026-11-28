# Hotelito: Producto

## Propósito
Hotelito es una plataforma SaaS multi-tenant, accesible y muy intuitiva, para administrar habitaciones, reservas, huéspedes y la operación diaria de hoteles pequeños (de 5 a 30 habitaciones). Está pensada para posadas, hoteles boutique y pequeños hoteles de Pueblos Mágicos de México.

Principios:
- Una persona sin experiencia técnica debe poder usarla sin capacitación.
- Pocas pantallas, acciones claras y flujos cortos (reservar, hacer check-in, hacer check-out).
- Nada de complejidad innecesaria: si una función no sirve a un hotel pequeño, no entra.

## Marca
- El nombre comercial se escribe **HotelITo** (con "IT" resaltado) en el logotipo, el landing, los encabezados y el texto de marketing.
- En contextos formales o informativos se escribe **Hotelito**: título de la pestaña, `APP_NAME`, correos, avisos legales y de derechos reservados, mensajes de soporte y documentación técnica.
- En el logotipo, "IT" va en turquesa y más grueso. El texto accesible (`aria-label`) siempre dice "Hotelito".
- El ícono del logotipo (`public/logo.svg` y `Components/BrandMark.vue`) es un arco colonial con puerta turquesa y farol ámbar sobre bugambilia.

## Idioma
- **Interfaz de usuario**: todo texto visible (etiquetas, botones, validaciones, mensajes de error, correos, notificaciones) va en **español de México**, con tono cálido, claro y cercano. Ejemplo: "No encontramos esa reservación. Revisa el folio e inténtalo de nuevo."
- **Código**: modelos, controladores, variables, tablas, columnas, rutas técnicas, nombres de clases/componentes y comentarios van en **inglés**.
- Los textos de la interfaz se guardan en archivos de traducción (`lang/es_MX` o equivalente), no se escriben fijos en el código cuando sea práctico. `app.locale` es `es_MX`.
- Formatos regionales: fechas `DD/MM/AAAA`, moneda MXN (`$1,250.00 MXN`), zona horaria `America/Mexico_City` por defecto.

## Identidad visual
- Diseño moderno, limpio, colorido y acogedor, inspirado en la calidez de los Pueblos Mágicos: acentos **terracota**, **bugambilia** y **turquesa** sobre fondos claros y muy legibles.
- Evitar interfaces grises, frías o sobrecargadas, al estilo de un ERP antiguo.
- Mucho espacio en blanco, tarjetas con esquinas redondeadas, tipografía grande y legible, iconografía simple.
- Contraste suficiente (WCAG AA) y objetivos táctiles cómodos, porque se usará en recepción, tabletas y celulares.
- Estados con color y texto (no solo color): disponible, ocupada, limpieza, mantenimiento, reservada.
- Los colores se definen una sola vez como tema de Vuetify y no se escriben fijos en los componentes.
