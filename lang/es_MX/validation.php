<?php

return [
    'required' => 'Escribe tu :attribute.',
    'email' => 'Revisa tu :attribute, parece que no es un correo válido (por ejemplo, nombre@correo.com).',
    'string' => 'El campo :attribute debe ser texto.',
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'max' => [
        'string' => 'El campo :attribute no puede tener más de :max caracteres.',
    ],
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'unique' => 'Ya existe un registro con ese :attribute.',
    'exists' => 'El :attribute seleccionado no es válido.',
    'confirmed' => 'La confirmación de :attribute no coincide.',

    'attributes' => [
        'email' => 'correo electrónico',
        'password' => 'contraseña',
        'remember' => 'recordar sesión',
        'name' => 'nombre',
    ],
];
