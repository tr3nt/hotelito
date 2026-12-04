<?php

declare(strict_types=1);

return [
    'hotel_report' => [
        'subject' => ':report de :hotel (:date)',
        'greeting' => 'Hola,',
        'intro' => 'Este es el reporte «:report» de :hotel, con los datos al :date.',
        'requested_by' => 'Lo solicitó :user (:role) desde el Asistente IA de Hotelito.',
        'salutation' => 'Hotelito',
        'footer' => 'Reporte generado automáticamente con los datos del hotel. Si no esperabas este correo, puedes ignorarlo.',
        'action' => 'Abrir Hotelito',
        'low_supplies' => [
            'all_sufficient' => 'Todos los insumos están suficientes. No hay nada agotado ni por terminarse.',
            'out_of_stock' => 'Agotados',
            'low' => 'Por terminarse',
            'note' => 'Nota: :notes',
            'updated' => 'actualizado el :date',
        ],
        'today_summary' => [
            'arrivals' => 'Llegadas de hoy (:count)',
            'departures' => 'Salidas de hoy (:count)',
            'none' => 'Ninguna.',
            'rooms' => 'Habitaciones',
            'rooms_active' => 'Activas: :count',
            'rooms_occupied' => 'Ocupadas: :count',
            'rooms_cleaning' => 'En limpieza: :count',
            'rooms_maintenance' => 'En mantenimiento: :count',
            'supplies' => 'Insumos',
            'supplies_out' => 'Agotados: :count',
            'supplies_low' => 'Por terminarse: :count',
        ],
        'rooms_status' => [
            'summary' => 'Ocupadas: :occupied. Reservadas para hoy: :reserved. Libres: :free.',
            'none' => 'El hotel todavía no tiene habitaciones activas.',
            'guest' => 'huésped: :guest, sale el :date',
            'reserved_for' => 'a nombre de :guest',
            'state_free' => 'libre',
            'state_reserved' => 'reservada',
            'state_occupied' => 'ocupada',
        ],
        'monthly_balance' => [
            'period' => 'Del :from al :to.',
            'income' => 'Ingresos cobrados: :amount',
            'refunds' => 'Reembolsos: :amount',
            'net_income' => 'Ingresos netos: :amount',
            'events' => 'Ingresos por eventos: :amount',
            'staff' => 'Pagos al personal: :amount',
            'expenses' => 'Gastos operativos: :amount',
            'net_profit' => 'Utilidad estimada: :amount',
            'expenses_by_category' => 'Gastos por categoría',
        ],
    ],
];
