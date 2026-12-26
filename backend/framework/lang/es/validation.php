<?php
defined('ABSPATH') || exit;
return [

  'required'   => "El campo '{field}' es requerido.",
  'unique'     => "El valor de '{field}' ya está registrado.",
  'owner_unique' => "Ya existe un registro con ese '{field}' para este usuario (quizá en la papelera).",
  'exists'     => "El valor de '{field}' no existe.",
  'email'      => 'El email no tiene un formato válido.',
  'in'         => "El valor de '{field}' no es válido.",
  'min_length' => "El campo '{field}' debe tener al menos {min} caracteres.",
  'max_length' => "El campo '{field}' no puede pasar de {max} caracteres.",
  'min'        => "El campo '{field}' debe ser {min} o más.",
  'max'        => "El campo '{field}' debe ser {max} o menos.",
  'url'        => "El campo '{field}' no es una URL válida.",
  'phone'      => "El campo '{field}' no es un teléfono válido.",
  'date'       => "El campo '{field}' no es una fecha válida.",
  'no_changes' => 'No hay campos para actualizar.',
];
