<?php

return [
    'not_utf8' => 'El XML debe estar codificado en UTF-8, como lo emite el SAT. Descárgalo de nuevo desde tu proveedor de facturación.',
    'duplicate' => 'Esta factura (UUID) ya fue cargada anteriormente.',
    'reservation_only_income' => 'Solo una factura de ingreso se puede vincular a una reserva.',
    'reservation_not_found' => 'No encontramos esa reserva. Revisa que sea de tu hotel.',
    'reservation_already_invoiced' => 'La reserva :code ya tiene una factura de ingreso. Quita el XML anterior antes de cargar otro.',
    'pdf_too_many_concepts' => 'Esta factura tiene demasiados conceptos para hacerle el PDF. Descarga el XML y genera el PDF en tu proveedor de facturación.',
    'pdf_unreadable' => 'No pudimos leer el XML guardado para hacer el PDF. Descarga el XML y revisa el archivo.',
    'created' => 'Listo, guardamos la factura :reference.',
    'created_for_reservation' => 'Listo, guardamos la factura :reference y marcamos la reserva :code como facturada.',
    'deleted' => 'Quitamos la factura :reference.',
    'deleted_pending' => 'Quitamos la factura :reference. La reserva :code vuelve a estar pendiente por facturar.',

    'xml_required' => 'Elige el archivo XML de la factura.',
    'xml_file' => 'No pudimos recibir el archivo. Inténtalo de nuevo.',
    'xml_extension' => 'El archivo debe ser un XML (.xml).',
    'xml_max' => 'El archivo pesa demasiado. El XML de una factura debe pesar máximo 2 MB.',
    'xml_uploaded' => 'No pudimos subir el archivo. Revisa que pese menos de 2 MB e inténtalo de nuevo.',
    'type_required' => 'Indica si la factura es de ingreso o de egreso.',
    'type_in' => 'El tipo de factura debe ser ingreso o egreso.',
    'reservation_integer' => 'La reserva elegida no es válida.',
    'notes_max' => 'La nota es muy larga, usa máximo 300 caracteres.',
    'notes_string' => 'La nota debe ser texto.',
    'date_invalid' => 'La fecha no es válida. Usa el formato AAAA-MM-DD.',
    'tab_in' => 'La pestaña elegida no existe.',
    'search_max' => 'La búsqueda es muy larga, usa máximo 100 caracteres.',
];
