<?php
defined('ABSPATH') || exit;
return [

  'not_found'          => 'Resource not found.',
  'resource_not_found' => '{resource} not found.',
  'route_not_found'    => 'Route not found.',
  'method_not_allowed' => 'This route exists, but not with this method. Use: {allowed}.',
  'query_timeout'      => 'This took too long, so it was stopped to keep the site fast. Try again with less data.',
  'migration_failed'   => '{plugin}: the database update failed and will be retried in a few minutes. Detail: {error}',

  'farewell' => [
    'title'   => 'Before you go… help us get better! 🙏',
    'intro'   => 'Tell us honestly why you are leaving {plugin}. We read every answer, and yours can shape the next version.',
    'reason_temporary'       => "It's temporary, I'll be back",
    'reason_not_working'     => "Something isn't working",
    'reason_missing_feature' => "It's missing something I need",
    'reason_too_complex'     => "It's hard to use",
    'reason_slow'            => 'It slowed down my site',
    'reason_better_plugin'   => 'I found a better plugin',
    'reason_other'           => 'Other',
    'ask_not_working'     => 'What happened? Every detail helps us fix it fast.',
    'ask_missing_feature' => 'What were you looking for? We might build it next.',
    'ask_too_complex'     => 'What got in your way? We want it to feel easy.',
    'ask_slow'            => 'Where did you notice it? We take speed seriously.',
    'ask_better_plugin'   => 'Which one, and what does it do better?',
    'ask_other'           => 'Tell us everything, we are listening.',
    'sent'    => 'Also sent: version, dates, site address, etc.',
    'pick'    => 'Pick a reason first, or skip.',
    'skip'    => 'Skip & deactivate',
    'send'    => 'Send & deactivate',
    'sending' => 'Sending…',
    'close'   => 'Close',
  ],
];
