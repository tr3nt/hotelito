<?php

return [
    'capabilities' => [
        'access_front_desk' => 'Entrar a recepción: inicio, reservas, huéspedes, caja y listado de habitaciones',
        'housekeeping_board' => 'Ver el tablero de limpieza y marcar habitaciones como limpias o con falla',
        'view_reservations' => 'Ver el calendario, crear y editar reservas, hacer check-in, check-out y cancelar',
        'room_status' => 'Cambiar el estado de las habitaciones (limpieza y mantenimiento)',
        'guests' => 'Registrar y editar huéspedes',
        'record_payments' => 'Registrar pagos y ver el corte de caja',
        'delete_guests' => 'Eliminar huéspedes',
        'manage_rooms' => 'Crear, editar y eliminar habitaciones y tipos de habitación',
        'refund_payments' => 'Registrar devoluciones',
        'delete_payments' => 'Eliminar pagos y devoluciones',
        'manage_team' => 'Administrar al equipo (altas, roles y accesos)',
        'manage_settings' => 'Cambiar la configuración del hotel (datos, horarios y políticas)',
        'manage_staff' => 'Administrar al personal: sueldos, propinas y adelantos',
        'manage_expenses' => 'Registrar gastos operativos y ver el balance mensual',
        'manage_supplies' => 'Administrar el catálogo de insumos y los productos del frigobar',
        'manage_logo' => 'Subir, cambiar o quitar el logo del hotel',
        'manage_public_api' => 'Conectar el sitio web del hotel: llave de acceso y orígenes permitidos',
    ],
    'member_created' => 'Listo, agregamos a «:name» al equipo como :role.',
    'member_updated' => 'Guardamos los cambios de «:name».',
    'member_activated' => '«:name» ya puede entrar de nuevo al sistema.',
    'member_deactivated' => '«:name» ya no puede entrar al sistema. Su historial se conserva.',
    'cannot_deactivate_yourself' => 'No puedes desactivar tu propia cuenta. Pídele a otro dueño que lo haga si es necesario.',
    'last_owner_role' => 'Eres el único dueño activo del hotel. Nombra a otro dueño antes de cambiar tu propio rol.',
];
