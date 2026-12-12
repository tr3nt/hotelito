# Guía del portal de Hotelito

Esta guía describe las pantallas reales del portal. El menú lateral muestra solo lo que el rol de cada persona puede usar. Los roles son Dueño, Encargado, Recepcionista y Limpieza / Camarista.

## reservations
Crear y administrar reservas: calendario, check-in, check-out, cargos extra, cuenta impresa, confirmación por WhatsApp y cancelaciones.

Roles: Dueño, Encargado y Recepcionista hacen todo lo de esta sección. Limpieza / Camarista no entra a Reservas. Solo Dueño y Encargado pueden eliminar cargos y pagos.

### Ver reservas
1. Menú **Reservas**.
2. Arriba elige la vista **Calendario** (habitaciones por semana, con los botones **Semana anterior**, **Hoy** y **Semana siguiente**) o **Listado**.
3. En el listado puedes buscar por código o huésped, filtrar por **Estado** y usar **Limpiar**.
4. Toca una reserva (barra del calendario o ícono de ojo en el listado) para abrir su detalle.

### Ver eventos en calendario
Si tu hotel tiene espacios registrados (salones, jardines u otros), aparece un tercer botón **Eventos** junto a Calendario y Listado. La vista muestra un calendario de 14 días con los espacios en la columna izquierda y los eventos apilados por horario en cada día. Usa **Semana anterior**, **Hoy** y **Semana siguiente** para navegar. Toca un evento para ver sus detalles (horario, cliente, total, saldo) y administrarlo; toca una celda vacía para crear un evento en ese espacio y día.

### Crear una reserva
1. Menú **Reservas** → botón **Nueva reserva**. Atajo: en el calendario toca un día libre de una habitación y el formulario se abre con ese día y esa habitación.
2. Elige **Entrada** y **Salida**.
3. En **Habitación disponible** aparecen solo las habitaciones libres en esas fechas.
4. En **Buscar huésped** escribe nombre, teléfono o correo. Si es un huésped nuevo, primero regístralo en el menú **Huéspedes**.
5. Indica **Adultos** y **Niños**, y **¿Cómo llegó la reserva?** (Directa / Mostrador, WhatsApp, Teléfono, Booking.com, Airbnb u Otro).
6. La **Tarifa por noche** se calcula sola con las temporadas. Si quieres un precio especial, cámbiala a mano.
7. Si ya pagaron algo, llena **Anticipo pagado** y **¿Cómo pagó el anticipo?**. Si no, déjalo vacío.
8. Opcional: **Notas**. Pulsa **Crear reserva**. Las reservas creadas a mano quedan **Confirmadas**; las que crea la IA quedan **Pendientes**.

### Estados de una reserva
Pendiente → Confirmada → Hospedado → Finalizada. También existen Cancelada y No se presentó. Cada fila del listado tiene un botón rápido según su estado: **Confirmar**, **Check-in** o **Check-out**.

### Check-in
1. Menú **Reservas** → busca la reserva (debe estar **Confirmada**; si está **Pendiente**, primero pulsa **Confirmar**).
2. Pulsa **Check-in** en su fila, o abre el detalle y elige **Hacer check-in**.
3. Confirma con **Hacer check-in**. Si la habitación está en limpieza o en mantenimiento, el aviso te lo dice antes de confirmar.

### Check-out
1. Menú **Reservas** → reserva en estado **Hospedado**.
2. Pulsa **Check-out** (o **Hacer check-out** en el detalle) y confirma.
3. La habitación pasa a **En limpieza**. Si queda saldo pendiente, el aviso lo muestra; el sistema no impide la salida.

### Consumos y cargos extra
1. Abre el detalle de la reserva (solo reservas vigentes: Pendiente, Confirmada u Hospedado).
2. En **Consumos y cargos extra** pulsa **Agregar cargo**.
3. Elige **Tipo de cargo** (Servicio a la habitación / Restaurante, Bar / Minibar, Lavandería, Spa / Amenidades, Late check-out / Early check-in, Persona o cama extra, Otros cargos).
4. Escribe **¿Qué se consumió?**, la **Cantidad** y el **Precio de cada uno**, y pulsa **Agregar cargo**. El total y el saldo se actualizan solos.
5. Para quitar un cargo se usa el ícono de basura junto al cargo. Solo Dueño y Encargado pueden hacerlo.

### Cobros y devoluciones de la reserva
1. En el detalle, sección **Pagos y devoluciones** → **Registrar pago / devolución**. Los detalles están en el tema `payments`.

### Imprimir la cuenta
1. En el detalle de la reserva pulsa **Ver cuenta / Imprimir**.
2. Se abre el **Estado de cuenta** con hospedaje, consumos, pagos y saldo pendiente.
3. Pulsa **Imprimir**.

### Enviar confirmación por WhatsApp
1. En el detalle de una reserva vigente que tenga el teléfono del huésped, pulsa **Enviar confirmación por WhatsApp**.
2. Se abre WhatsApp con el mensaje ya escrito. El huésped lo recibe hasta que tú lo envíes.

### Editar, cancelar o marcar «No se presentó»
1. Detalle de la reserva → **Editar** (solo reservas vigentes) para cambiar fechas, habitación, personas, tarifa o notas.
2. Para cancelar: en **¿Qué quieres hacer?** elige **Cancelar reserva** y confirma con **Sí, cancelar**. Solo se puede cancelar una reserva Pendiente o Confirmada.
3. Si el huésped no llegó: **No se presentó** y confirma con **Marcar**.
4. En ambos casos las fechas quedan libres en el calendario.

### Facturación (opcional)
1. Abre el detalle de la reserva. En la sección **Facturación** verás el botón **Agregar factura** (si no requiere) o **Editar factura** (si ya está configurada).
2. En el diálogo de facturación activa **Esta reserva requiere factura** si necesitas facturar.
3. Si la activas, elige el **Estado de facturación**: **Pendiente por facturar** (aún no emitida) o **Facturada** (ya emitida).
4. Opcionalmente agrega el **Folio de factura** (referencia de tu sistema de facturación).
5. En **Datos fiscales del huésped** aparecen el **RFC**, **Razón social**, **Código postal fiscal**, **Régimen fiscal** y **Uso de CFDI** del huésped (si están completos). Un botón **Copiar datos fiscales** copia todo al portapapeles para pegarlo en tu portal del SAT o sistema de facturación.
6. Si faltan datos fiscales, edita la ficha del huésped en **Huéspedes** (sección **Datos fiscales (opcional)**).
7. Pulsa **Guardar facturación**.

### Filtrar por estado de facturación
1. En el **Listado** de reservas, en la barra de **Filtros**, usa el selector **Factura** para filtrar: **Todas**, **Pendiente por facturar** o **Facturada**.
2. Cada reserva con facturación requerida muestra un chip con su estado (ámbar si está **Pendiente**, verde si está **Facturada**).
3. Al tocar el chip de facturación puedes editar el estado rápidamente.

### Reservas que llegan del sitio web o de Telegram
1. Cuando alguien reserva una habitación desde el sitio web del hotel o desde Telegram, aparece un aviso arriba a la derecha (por ejemplo «Nueva reservación desde el sitio web: RES-0007 · Ana Ramírez») con el botón **Ver**.
2. Lo mismo pasa con las solicitudes de evento que llegan del sitio web. Quedan **Pendientes** (los eventos, «Por aprobar») hasta que el hotel las confirme.
3. Si estás en **Reservas**, **Eventos** o **Inicio**, el calendario y los resúmenes se actualizan solos, sin cerrar lo que tengas abierto ni borrar lo que estés escribiendo. Los avisos llegan cada 15 segundos mientras tienes la pestaña a la vista.

Pantalla para abrir con `navigate_to_section`: `reservations`.

## rooms
Habitaciones, su estado de limpieza, la ocupación real de hoy y los tipos de habitación.

Roles: todos los que entran a recepción (Dueño, Encargado, Recepcionista) ven las habitaciones y cambian su estado. Solo Dueño y Encargado crean, editan y eliminan habitaciones y tipos. Limpieza / Camarista usa el menú **Limpieza** (tema `housekeeping_and_supplies`).

### Estado físico y ocupación real
- El **estado de limpieza** de la habitación es: **Limpia / Lista**, **En limpieza**, **Mantenimiento** o **Fuera de servicio**.
- La **ocupación** es independiente: una habitación está **Ocupada** cuando tiene una reserva en estado Hospedado (con la fecha de salida) y **Libre** si no. Una habitación ocupada puede estar «En limpieza» por el aseo de la estancia.
- Al hacer check-out la habitación pasa a **En limpieza**.

### Ver y cambiar el estado
1. Menú **Habitaciones** (pestaña **Habitaciones**).
2. Filtra con **Buscar por número o nombre**, **Tipo de habitación**, **Estado** o los botones **Todas / Ocupadas / Desocupadas** de «Ocupación de hoy». Usa **Limpiar** para quitar filtros.
3. En la tarjeta de la habitación toca el chip de **Estado de limpieza** y elige el nuevo estado.

### Crear una habitación (Dueño y Encargado)
1. Antes necesitas al menos un tipo de habitación (ver abajo).
2. Menú **Habitaciones** → **Nueva habitación**.
3. Llena **Número o nombre** (por ejemplo 101 o Cabaña Copal), **Piso** (opcional), **Tipo de habitación**, **Estado**, **Notas** y el interruptor **Habitación activa**.
4. Pulsa **Crear habitación**. En la tarjeta están **Editar** y **Eliminar**. No se puede eliminar una habitación que ya tiene reservas; desactívala en su lugar.

### Tipos de habitación (Dueño y Encargado)
1. Menú **Habitaciones** → pestaña **Tipos de habitación** → **Nuevo tipo de habitación**.
2. Llena **Nombre**, **Tarifa base por noche**, **Máximo de personas**, **Camas** (opcional), **Descripción** (opcional) y **Tipo activo**.
3. Pulsa **Crear tipo**. Con **Editar** y **Eliminar** los administras. No se puede eliminar un tipo que tiene habitaciones asignadas ni temporadas con tarifa propia.
4. Recepcionista puede ver los tipos, pero no cambiarlos.

Pantallas para abrir con `navigate_to_section`: `rooms` y `room_types`.

## spaces
Espacios del hotel: salones, jardines, restaurantes y otros espacios para eventos, con capacidad y esquema de cobro.

Roles: solo Dueño y Encargado crean, editan y eliminan espacios y tipos. Recepcionista solo consulta.

### Tipos de espacio
1. Menú **Habitaciones** → pestaña **Espacios** → pestaña **Tipos de espacio** → **Nuevo tipo de espacio**.
2. Llena **Nombre** (por ejemplo Salón Bugambilia), **Capacidad máxima**, **Descripción** (opcional) y **Tipo activo**.
3. Pulsa **Crear tipo de espacio**. Con **Editar** y **Eliminar** los administras.

### Crear un espacio
1. Menú **Habitaciones** → pestaña **Espacios** → **Nuevo espacio**.
2. Llena **Nombre**, **Tipo de espacio**, **¿Cómo se cobra?** (Por evento, Por hora o Por día), **Precio base** (en pesos mexicanos) y activa **Espacio activo**.
3. Pulsa **Crear espacio**. **Editar** y **Eliminar** están en cada espacio.

Pantallas para abrir con `navigate_to_section`: `spaces` y `space_types`.

## space_bookings
Agendar eventos en los espacios del hotel: fecha, horario, anticipos y pagos.

Roles: Dueño, Encargado y Recepcionista crean, editan, cierran y ven los eventos. Esta opción aparece automáticamente en el menú lateral en cuanto el hotel registra al menos un espacio activo. Si no ves **Eventos** en tu menú, primero crea un espacio en **Habitaciones > Espacios**.

### Ver eventos
1. Menú **Eventos** → elige la vista **Calendario** (por semana) o **Listado**.
2. En el calendario toca un evento (o el ícono de ojo en el listado) para abrir el detalle.
3. Busca, filtra por **Estado** o usa **Limpiar** para quitar filtros.

### Crear un evento
1. Menú **Eventos** → **Nuevo evento**. Atajo: en el calendario toca una fecha libre y el formulario se abre con esa fecha.
2. Elige **Espacio**, **Inicio** (fecha y hora) y **Fin** (fecha y hora). El sistema evita empalmes con otros eventos.
3. Llena **Nombre del evento** (por ejemplo Boda de los López) y **Nombre del cliente**.
4. Si quieres, agrega **Notas** (especialidades, servicios extra).
5. Si ya pagaron anticipos, llena **Anticipos pagados** (en las **Cobros y pagos** del evento).
6. Pulsa **Crear evento**. Los eventos nuevos quedan en estado **Confirmado**.

### Cobros y devoluciones del evento
1. En el detalle del evento, sección **Cobros y pagos** → **Registrar pago / devolución**.
2. Escribe **Monto**, **Forma de pago** (Efectivo, Tarjeta, Transferencia u Otro) y **Fecha del pago**. Opcionales: referencia y notas.
3. Pulsa **Registrar pago**. Los pagos se suman en **Ingresos del evento** y aparecen en el **Balance Mensual**.

### Editar, cerrar o cancelar
1. Detalle del evento → **Editar** para cambiar espacio, horarios, cliente o notas.
2. **Cerrar evento** marca el evento como completo. **Cancelar evento** lo marca como cancelado; ambos quedan visibles en el histórico.
3. Los horarios quedan libres en el calendario cuando cierras o cancelas un evento.

Pantalla para abrir con `navigate_to_section`: `space_bookings`.

## seasonal_rates
Cambiar el precio en puentes, vacaciones y fechas especiales, noche por noche.

Roles: Dueño y Encargado crean, editan, activan y eliminan temporadas. Recepcionista solo las consulta.

### Crear una temporada
1. Menú **Habitaciones** → pestaña **Temporadas** → **Nueva temporada**.
2. **Nombre de la temporada** (por ejemplo Día de Muertos).
3. **Desde (inclusive)** y **Hasta (inclusive)**: ambas fechas cuentan.
4. **¿A qué habitaciones aplica?**: **Todo el hotel** o un tipo de habitación.
5. **¿Cómo se calcula el precio?**:
   - **Porcentaje sobre tarifa base**: escribe el **Porcentaje de ajuste**. 40 sube 40 % y -15 baja 15 %.
   - **Precio fijo por noche (MXN)**: escribe el **Precio por noche**. Solo está disponible si eliges un tipo de habitación.
6. Deja activo **Temporada activa** y pulsa **Crear temporada**.

### Cómo se elige el precio de cada noche
1. Solo cuentan las temporadas activas que cubren esa noche.
2. Una temporada de un tipo de habitación gana sobre una de todo el hotel.
3. Si dos están al mismo nivel, gana la creada más recientemente.
4. Sin temporada, se cobra la tarifa base del tipo. La noche de salida no se cobra.

### Administrarlas
- **Editar**, **Desactivar** / **Activar** y **Eliminar** están en cada fila de la tabla.
- Los cambios aplican a reservas nuevas; las reservas ya hechas conservan su precio.

Pantalla para abrir con `navigate_to_section`: `seasonal_rates`.

## guests
Directorio de huéspedes: alta, búsqueda, VIP, contacto por WhatsApp y datos fiscales.

Roles: Dueño, Encargado y Recepcionista registran y editan huéspedes. Solo Dueño y Encargado pueden eliminarlos.

### Registrar un huésped
1. Menú **Huéspedes** → **Nuevo huésped**.
2. Llena **Nombre(s)**, **Apellidos** y **País**. Opcionales: **Ciudad**, **Teléfono**, **Correo electrónico**, **Tipo de identificación** y **Número**, y **Notas** (preferencias, alergias).
3. Activa **Huésped VIP** si quieres que aparezca con la insignia VIP.
4. Despliega **Datos fiscales (opcional)** e ingresa **RFC**, **Razón social**, **Código postal fiscal**, **Régimen fiscal** y **Uso de CFDI** si necesitas facturar (todos opcionales).
5. Pulsa **Registrar huésped**.

### Buscar y revisar
1. En **Huéspedes** usa **Buscar por nombre, teléfono, correo o identificación**.
2. Activa **Solo VIP** para ver solo a los VIP. **Limpiar** quita los filtros.
3. Ícono de ojo: abre el detalle con contacto, notas, datos fiscales e **Historial de estancias**.
4. Ícono de lápiz: editar. Ícono de basura (solo Dueño y Encargado): eliminar; su historial de estancias se conserva.

### Contactar por WhatsApp
1. Si el huésped tiene teléfono, en su fila (y en su detalle) aparece el ícono de **WhatsApp**.
2. Al tocarlo se abre una conversación en WhatsApp con ese número.

Pantalla para abrir con `navigate_to_section`: `guests`.

## payments
Registrar cobros y devoluciones de una reserva, y revisar la caja del día.

Roles: Dueño, Encargado y Recepcionista registran pagos y ven la caja. Solo Dueño y Encargado registran devoluciones y eliminan movimientos.

### Registrar un cobro
1. Menú **Reservas** → abre la reserva → sección **Pagos y devoluciones** → **Registrar pago / devolución**.
2. Elige el tipo **Pago / Anticipo**.
3. Escribe el **Monto** (el sistema sugiere el saldo pendiente) y la **Forma de pago**: Efectivo, Tarjeta o Transferencia (SPEI), u Otro.
4. Opcional: la referencia (últimos 4 dígitos de la tarjeta o folio SPEI) y **Notas**.
5. Pulsa **Registrar pago**.

### Registrar una devolución (Dueño y Encargado)
1. En el mismo formulario elige el tipo **Devolución**.
2. El monto máximo es lo que la reserva lleva pagado.
3. Pulsa **Registrar devolución**. Un Recepcionista no puede hacerlo; debe pedírselo a un Encargado o al Dueño.

### Corte de caja
1. Menú **Caja / Finanzas** → pestaña **Cobros de reservas**.
2. Elige el periodo con los atajos **Hoy**, **Ayer**, **Últimos 7 días** o **Este mes**, o con **Desde** y **Hasta**.
3. Revisa **Neto en caja** (cobrado menos devuelto) y los totales por forma de pago, para cuadrar efectivo, tarjeta y transferencias.
4. Abajo, en **Movimientos**, puedes filtrar por **Forma de pago** y **Tipo de movimiento**, y buscar por reserva, huésped o referencia.
5. Para eliminar un movimiento usa el ícono de basura (solo Dueño y Encargado).

Pantalla para abrir con `navigate_to_section`: `payments`.

## cash_shifts
Abrir y cerrar turnos de caja con fondo inicial, resumen en vivo de pagos en efectivo/tarjeta/transferencia, y cuadre final.

Roles: Dueño, Encargado y Recepcionista abren y cierran turnos. Limpieza / Camarista no accede a esta sección.

### Abrir un turno
1. Menú **Caja / Finanzas** → pestaña **Corte de caja**.
2. Si no hay turno abierto, toca **Abrir turno**.
3. Escribe el **Fondo inicial en efectivo** (cantidad en pesos mexicanos) y pulsa **Abrir turno**.
4. El sistema empieza a registrar todos los pagos en efectivo, tarjeta y transferencia del turno.

### Monitorear el turno abierto
1. En la pantalla **Corte de caja** verás:
   - Quién abrió el turno, a qué hora y con cuánto fondo inicial.
   - **Resumen en vivo** con tres tarjetas: **Efectivo esperado en caja** (fondo inicial + pagos en efectivo netos del turno), **Tarjeta** y **Transferencia**.
2. Estos montos se actualizan con cada pago registrado en reservas o eventos.

### Cerrar un turno
1. Cuando termina el turno, toca **Cerrar turno** en la misma pantalla.
2. Cuenta el efectivo físico que hay en la caja y escribe el **Efectivo contado físicamente**.
3. El sistema muestra en vivo la **Diferencia**: **Cuadrado** (coincide), **Faltante** (hay menos), o **Sobrante** (hay más).
4. Opcionales: agrega **Notas del cierre** (por ejemplo si sabes a qué se debe una diferencia).
5. Pulsa **Cerrar turno**. El turno queda registrado en el **Historial de cortes**.

### Historial de cortes
1. En la misma pantalla, bajo la sección de turno actual, está la tabla de cortes cerrados.
2. Para cada corte ves:
   - Fecha y hora de apertura.
   - Quién abrió y quién cerró.
   - Fondo inicial, efectivo esperado y contado.
   - Montos de tarjeta y transferencia.
   - Un chip de **Diferencia** indicando si cuadró (verde), faltó (rojo) o sobró (ámbar).
   - Las notas, si las hay.
3. Puedes filtrar y paginar a través del historial.

Pantalla para abrir con `navigate_to_section`: `cash_shifts`.

## invoices
Facturas (CFDI) guardadas del hotel: **Ingresos** (las que el hotel expide), **Egresos** (compras, insumos y gastos) y un **Convertidor rápido** de XML a PDF. Hotelito no timbra facturas: guarda e imprime las que ya están timbradas.

Roles: Dueño y Encargado entran a todo. Contabilidad entra solo a esta sección y es la única que ve (además de ellos) las pestañas de Egresos. Recepcionista ve Ingresos y el Convertidor, sube XML de ingresos y los descarga, pero no ve Egresos ni elimina facturas. Limpieza / Camarista no entra a esta sección.

### Facturas de ingresos
1. Menú **Facturas** → pestaña **Ingresos**.
2. Filtra con **Desde** y **Hasta** (fecha de la factura) y con el buscador por cliente, RFC, folio o UUID. **Limpiar** quita los filtros. Arriba ves cuántas facturas coinciden y cuánto suman.
3. Pulsa **Subir XML de ingreso**, elige el XML (máximo 2 MB) y, si quieres, escribe una nota. La misma factura (UUID) no se puede cargar dos veces.
4. En cada fila: **Descargar XML** (el original, intacto, válido ante el SAT), **Ver PDF** (se abre en una pestaña nueva) y **Eliminar** (con confirmación; Recepcionista no elimina).

### Facturas de egresos (compras e insumos)
1. Menú **Facturas** → pestaña **Egresos** (solo Dueño, Encargado y Contabilidad).
2. Funciona igual que Ingresos: filtros, **Subir XML de egreso**, **Descargar XML**, **Ver PDF** y **Eliminar**. Aquí el buscador encuentra por proveedor, RFC, folio o UUID.

### Convertidor rápido
1. Menú **Facturas** → pestaña **Convertidor rápido**.
2. Arrastra el XML o pulsa **Elegir archivo XML**, revisa la tarjeta **Revisa tu factura**, elige logo, **Color de acento** y una nota opcional, y pulsa **Generar y descargar PDF** (o **Abrir en nueva pestaña**).
3. Este convertidor no guarda el XML. Para conservarlo, súbelo en Ingresos o Egresos.

### Factura de una reserva
1. Menú **Reservas** → abre la reserva → **Agregar factura** (o **Editar factura**).
2. En **Archivo CFDI (XML)** elige el XML y pulsa **Cargar XML**. Funciona con reservas recientes y pasadas.
3. La reserva queda **Facturada** sola, con el folio de la factura. Después puedes **Descargar XML**, **Ver PDF** (se abre en una pestaña nueva) o **Quitar XML** (si lo quitas, la reserva vuelve a **Pendiente por facturar**). En el listado de reservas con factura también aparecen los botones de XML y PDF.

### Rol Contabilidad
Es un rol para la persona que lleva las facturas (contador o contadora). Al iniciar sesión entra directo a **Facturas** y no ve ninguna otra sección: ni reservas, ni caja, ni personal, ni configuración, ni este asistente. Solo el Dueño crea o edita cuentas en **Equipo**.

Pantallas para abrir con `navigate_to_section`: `invoices` y `invoice_converter`.

## expenses_and_balance
Gastos operativos del hotel y balance del mes.

Roles: solo Dueño y Encargado. Recepcionista y Limpieza no ven estas pestañas.

### Registrar un gasto
1. Menú **Caja / Finanzas** → pestaña **Gastos operativos** → **Registrar gasto**.
2. Escribe **¿Qué se pagó?** (por ejemplo Recibo CFE noviembre).
3. Elige la **Categoría**: Servicios (luz, agua, internet, gas), Insumos y limpieza, Mantenimiento y reparaciones, Lavandería y blancos, Renta, Impuestos y permisos, u Otros gastos.
4. Llena **Monto**, **Fecha del gasto** y **¿Cómo se pagó?**. Opcionales: **Folio o referencia** y **Notas**.
5. Pulsa **Registrar gasto**.
6. En la lista, los íconos de lápiz y basura editan o eliminan un gasto. Los atajos **Esta semana**, **Este mes** y **Mes anterior** y los filtros **Categoría** y **Forma de pago** ayudan a revisar.

### Ver el balance
1. Menú **Caja / Finanzas** → pestaña **Balance**.
2. Elige **Este mes**, **Mes anterior**, **Últimos 3 meses** o fechas con **Desde** y **Hasta**.
3. Las tarjetas muestran **Ingresos por reservas**, **Pagos de personal**, **Gastos operativos** y **Utilidad estimada** (ingresos cobrados menos devoluciones, menos pagos de personal y gastos).
4. Más abajo están **Gastos por categoría** y **Flujo por forma de pago**.

Pantallas para abrir con `navigate_to_section`: `expenses` y `balance`.

## staff
Empleados, sueldos informales, propinas, bonos y adelantos.

Roles: solo Dueño y Encargado. Un empleado no necesita tener cuenta en el sistema.

### Dar de alta a un empleado
1. Menú **Personal** → pestaña **Empleados** → **Nuevo empleado**.
2. Llena **Nombre completo**, **Puesto** (por ejemplo Recamarera, Velador), **Se le paga** (Diario, Semanal, Quincenal o Mensual) y **Sueldo base**.
3. Opcionales: **Teléfono**, **Fecha de ingreso**, **Notas** y **Cuenta de acceso al sistema** (solo si esa persona también entra a Hotelito).
4. Pulsa **Agregar empleado**.

### Registrar un pago
1. En **Empleados**, en la fila de la persona, pulsa **Registrar pago**.
2. Elige el tipo: **Sueldo**, **Propina**, **Bono / Extra** o **Adelanto**.
3. Llena **Monto**, **Forma de pago** y **Fecha del pago**. Opcionales: **Periodo** (por ejemplo Semana 48) y **Notas**.
4. Pulsa **Registrar pago**. Estos pagos se suman en **Pagos de personal** del balance.

### Revisar y administrar
1. Pestaña **Pagos y propinas**: filtra por fechas, **Empleado** y **Tipo de pago**. El ícono de basura elimina un pago.
2. En **Empleados**: **Editar**, y **Desactivar** / **Activar**. Un empleado inactivo ya no aparece para pagos nuevos, pero su historial se conserva.

Pantalla para abrir con `navigate_to_section`: `staff`.

## housekeeping_and_supplies
Tablero de limpieza para tableta o celular, reporte de fallas, insumos con semáforo, alertas, lista de compras y frigobar.

Roles: todos los roles usan el menú **Limpieza**. Solo Dueño y Encargado administran el catálogo de insumos. Limpieza / Camarista solo ve este tablero.

### Marcar una habitación como limpia
1. Menú **Limpieza** → pestaña **Habitaciones**.
2. Los contadores de arriba (**Por limpiar**, **Mantenimiento** y **Listas**) filtran la lista al tocarlos; **Actualizar lista** la recarga.
3. En una habitación **En limpieza** pulsa **Marcar como limpia**. Recepción ve el cambio de inmediato.
4. Una habitación con la etiqueta **Prioridad: llega hoy** debe prepararse primero.

### Reportar una falla
1. En una habitación **En limpieza** pulsa **Reportar falla**.
2. Escribe **¿Qué falló?** y pulsa **Reportar falla**.
3. La habitación queda en **Mantenimiento** con la falla anotada, hasta que alguien pulse **Marcar como lista**.

### Registrar consumo del frigobar
1. En una habitación ocupada, pulsa **Frigobar**.
2. Toca el producto consumido, ajusta la **Cantidad** con los botones y pulsa **Registrar consumo**.
3. El consumo se carga a la cuenta de la reserva del huésped. Solo funciona con productos de frigobar que tengan precio de venta.

### Semáforo de insumos
1. Menú **Limpieza** → pestaña **Insumos**. Puedes filtrar por estado (**Todos**, **Agotados**, **Por terminarse**, **Suficientes**) y por **Categoría**.
2. En cada insumo toca **Suficiente**, **Por terminarse** o **Agotado**.
3. Se abre una ventana para una nota opcional (por ejemplo «Quedan 2 paquetes en bodega»). Pulsa **Reportar**.
4. Cuando un insumo pasa a **Por terminarse** o **Agotado**, el sistema envía un correo de alerta a los Dueños y Encargados activos (menos a quien lo reportó).

### Lista de compras por WhatsApp
1. En la pestaña **Insumos** pulsa **Enviar lista de compras por WhatsApp**.
2. Se abre WhatsApp con la lista de lo **Agotado** y lo **Por terminarse**. El botón no está disponible si todo está suficiente.

### Administrar el catálogo (Dueño y Encargado)
1. Pestaña **Insumos** → **Nuevo insumo**.
2. Llena **Nombre**, **Categoría** (Baño, Limpieza, Blancos y toallas, Amenidades, Frigobar, Otros), **Precio de venta** (solo para productos del frigobar que se cobran al huésped), **Nota**, **Cantidad a comprar** (opcional, ej. "2 cajas" o "10 litros", referencia para saber cuánto pedir cuando el semáforo indique alerta) e **Insumo activo**.
3. Pulsa **Agregar insumo**. **Editar** y **Eliminar** están en cada insumo.

Pantallas para abrir con `navigate_to_section`: `housekeeping` y `supplies`.

## team_and_roles
Alta de usuarios, roles y desactivación de cuentas.

Roles: solo el Dueño administra el equipo.

### Roles
- **Dueño**: control total del hotel, incluido el equipo y la configuración.
- **Encargado**: opera todo el hotel (reservas, habitaciones, caja, gastos, personal e insumos), pero no administra al equipo ni la configuración.
- **Recepcionista**: atiende el mostrador: reservas, huéspedes, cobros y estado de las habitaciones. No registra devoluciones, no administra habitaciones ni ve gastos o balance.
- **Limpieza / Camarista**: solo ve el tablero de limpieza (marca habitaciones y reporta insumos). No entra a reservas, huéspedes ni pagos.
- **Contabilidad**: solo entra a **Facturas** (ingresos, egresos y convertidor de XML a PDF). Al iniciar sesión llega directo ahí y no ve ninguna otra sección, ni el tablero de limpieza.

### Agregar a una persona
1. Menú **Equipo** → **Agregar miembro**.
2. Llena **Nombre completo**, **Correo electrónico** (con ese correo inicia sesión), **Rol** y **Contraseña temporal**.
3. Pulsa **Agregar al equipo**. Comparte la contraseña con la persona.

### Editar o cambiar el rol
1. En la tabla pulsa **Editar**.
2. Cambia nombre, correo o **Rol**. **Nueva contraseña (opcional)** déjala vacía para conservar la actual.
3. Si eres el único Dueño activo, primero nombra a otro Dueño antes de cambiar tu propio rol.

### Desactivar o activar una cuenta
1. En la fila de la persona pulsa **Desactivar** (o **Activar**) y confirma.
2. Una cuenta desactivada ya no puede entrar, aunque tenga la sesión abierta. Su historial se conserva. No puedes desactivar tu propia cuenta.

La tabla **¿Qué puede hacer cada rol?**, al final de la pantalla, resume los permisos.

Pantalla para abrir con `navigate_to_section`: `team`.

## settings
Datos del hotel, zona horaria, horarios, políticas y conocimiento de la IA.

Roles: solo el Dueño. Las instrucciones de la IA las edita únicamente el Dueño; los demás roles de recepción solo las leen.

### Datos y horarios del hotel
1. Menú **Configuración**.
2. En **Datos generales y contacto**: **Nombre del hotel**, **Dirección**, **Ciudad**, **Estado**, **Teléfono**, **WhatsApp del hotel** y **Correo electrónico**.
3. En **Horarios y operación**: **Hora de check-in**, **Hora de check-out**, **Zona horaria** (define qué día es «hoy» para llegadas, salidas y corte de caja) y **Anticipo sugerido** (porcentaje del total).
4. En **Políticas del hotel**: **Política de cancelación** y **Reglamento interno y notas para huéspedes**.
5. Pulsa **Guardar cambios**.

### Instrucciones para la IA
1. Menú **Asistente IA** → panel **Instrucciones para la IA**.
2. Escribe en **Instrucciones o preguntas frecuentes** lo que el asistente y la recepcionista de WhatsApp deben saber (mascotas, estacionamiento, desayunos, etc.). La IA ya conoce los datos, horarios, políticas y habitaciones del hotel.
3. Pulsa **Guardar instrucciones**.

### Logo del hotel
1. Menú **Configuración** → tarjeta **Logo del hotel**. Solo el Dueño entra a Configuración.
2. Elige una imagen PNG, JPG o WebP de máximo 2 MB (no se aceptan SVG). Verás una vista previa antes de guardar.
3. Pulsa **Guardar logo**. El logo aparece en el menú lateral en lugar del ícono de Hotelito. Subir otra imagen reemplaza la anterior.
4. **Quitar logo** (pide confirmación) borra la imagen y regresa el ícono de Hotelito.

### Integración web (sitio web del hotel)
1. Menú **Configuración** → tarjeta **Integración web**. Solo el Dueño entra a Configuración, así que él conecta el sitio web del hotel con Hotelito.
2. Pulsa **Generar API Key**, copia la llave con **Copiar llave** y guárdala en un lugar seguro: solo se muestra una vez. Si ya existe una, **Regenerar API Key** deja de funcionar la anterior de inmediato.
3. Opcional: en **Dominios permitidos** escribe los sitios que podrán usarla (por ejemplo https://hotelposada.com). Si lo dejas vacío, cualquier sitio que tenga la llave puede consultar la API.
4. Activa **Activar integración con sitio web externo** y pulsa **Guardar configuración**.
5. **Ver ejemplos de conexión** muestra el código listo para copiar: las solicitudes de reserva llegan como Pendientes y las de eventos como «Por aprobar».

### Recepcionista IA en WhatsApp
1. Menú **Asistente IA** → **Conexión con WhatsApp Cloud API**.
2. Copia la **Dirección del webhook** y pégala en Meta for Developers (WhatsApp, Configuración).
3. Llena **Phone Number ID** y **Access Token**, activa **Activar Recepcionista IA en WhatsApp** y pulsa **Guardar conexión**.

### Modo oscuro
En la barra superior, a la derecha, encontrarás un botón con icono de **sol** (modo claro) o **luna** (modo oscuro). Tócalo para cambiar entre tema claro y tema oscuro. Hotelito recuerda tu elección.

Pantalla para abrir con `navigate_to_section`: `settings`.
