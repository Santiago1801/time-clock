<?php

return [

    'errors' => [
        'device_not_enrolled' => 'Este dispositivo no está registrado para el reloj marcador.',
        'too_many_attempts' => 'Demasiados intentos. Intente más tarde.',
        'invalid_credentials' => 'Código de empleado o PIN inválido.',
        'already_clocked_in' => 'Ya hay una entrada abierta; registre la salida primero.',
        'not_clocked_in' => 'No hay una entrada abierta para registrar la salida.',
        'punch_rejected' => 'La marca fue rechazada.',

        'incomplete_correction' => 'A la corrección le faltan datos requeridos para su acción.',
        'punch_not_found' => 'Esa marca no existe para este empleado.',
        'adjustment_not_found' => 'Esa marca agregada no existe para este empleado.',
        'already_voided' => 'Esa marca ya fue anulada.',
        'punch_voided' => 'Una marca anulada no se puede corregir.',
        'not_flagged' => 'Esa marca no está marcada para revisión.',
        'invalid_timeline' => 'La corrección dejaría una secuencia inválida (dos entradas seguidas o una salida sin entrada).',
        'future_time' => 'La hora no puede estar en el futuro.',
        'too_old' => 'No se pueden corregir marcas de hace más de :days días.',
        'reason_too_short' => 'El motivo debe tener al menos :min caracteres.',
        'self_adjustment' => 'Un administrador no puede corregir sus propias marcas.',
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
        'adjusted' => 'Ajustado',
        'adjustment_notes' => 'Notas de ajuste',
        'yes' => 'Sí',
        'no' => 'No',
        'actions' => [
            'add' => 'Agregar',
            'void' => 'Anular',
            'retime' => 'Cambiar hora',
            'confirm' => 'Confirmar',
        ],
    ],

];
