<?php

return [

    'errors' => [
        'device_not_enrolled' => 'Este dispositivo no está registrado para el reloj marcador.',
        'too_many_attempts' => 'Demasiados intentos. Intente más tarde.',
        'invalid_credentials' => 'Código de empleado o PIN inválido.',
        'already_clocked_in' => 'Ya hay una entrada abierta; registre la salida primero.',
        'not_clocked_in' => 'No hay una entrada abierta para registrar la salida.',
        'punch_rejected' => 'La marca fue rechazada.',
    ],

    'validation' => [
        'pin_format' => 'El PIN debe tener entre :min y :max dígitos.',
        'report_range' => 'El rango no puede superar :days días.',
    ],

    'export' => [
        'employee' => 'Empleado',
        'code' => 'Código',
        'date' => 'Fecha',
        'in' => 'Entrada',
        'out' => 'Salida',
        'hours' => 'Horas',
        'needs_review' => 'Requiere revisión',
        'yes' => 'Sí',
        'no' => 'No',
    ],

];
