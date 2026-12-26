<?php
defined('ABSPATH') || exit;
return [

  'required'   => "The '{field}' field is required.",
  'unique'     => "The value of '{field}' is already taken.",
  'owner_unique' => "A record with that '{field}' already exists for this user (possibly in the trash).",
  'exists'     => "The value of '{field}' does not exist.",
  'email'      => 'Invalid email format.',
  'in'         => "The '{field}' value is not valid.",
  'min_length' => "The '{field}' field must be at least {min} characters.",
  'max_length' => "The '{field}' field cannot exceed {max} characters.",
  'min'        => "The '{field}' field must be {min} or more.",
  'max'        => "The '{field}' field must be {max} or less.",
  'url'        => "The '{field}' field is not a valid URL.",
  'phone'      => "The '{field}' field is not a valid phone number.",
  'date'       => "The '{field}' field is not a valid date.",
  'no_changes' => 'No fields to update.',
];
