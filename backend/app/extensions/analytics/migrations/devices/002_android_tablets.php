<?php

defined('ABSPATH') || exit;

return "UPDATE {prefix}devices SET device_type = 'Tablet'
  WHERE device_type = 'Mobile' AND user_agent LIKE '%Android%' AND user_agent NOT LIKE '%Mobile%'";
