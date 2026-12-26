<?php

defined('ABSPATH') || exit;

return [
  '2026-10-20-welcome' => [
    'for'    => 'installs',
    'since'  => '0.2.13',
    'wizard' => ['skip' => false, 'where' => 'welcome', 'steps' => [
      ['image' => 'extensions/analytics/assets/img/welcome/welcome-1.webp', 'image_alt' => '{{analytics.welcome.s1_img}}', 'title' => '{{analytics.welcome.s1_title}}', 'text' => '{{analytics.welcome.s1_text}}',
       'quote' => '{{analytics.welcome.s1_quote}}',
       'points' => ['{{analytics.welcome.s1_p1}}', '{{analytics.welcome.s1_p2}}', '{{analytics.welcome.s1_p3}}'],
       'by_type' => [
         'store' => '{{analytics.welcome.for_store}}',
         'digital' => '{{analytics.welcome.for_digital}}',
         'local' => '{{analytics.welcome.for_local}}',
         'restaurant' => '{{analytics.welcome.for_restaurant}}',
         'company' => '{{analytics.welcome.for_company}}',
         'agency' => '{{analytics.welcome.for_agency}}',
         'blog' => '{{analytics.welcome.for_blog}}',
         'personal' => '{{analytics.welcome.for_personal}}',
         'nonprofit' => '{{analytics.welcome.for_nonprofit}}',
       ]],
      ['image' => 'extensions/analytics/assets/img/welcome/welcome-2.webp', 'image_alt' => '{{analytics.welcome.s2_img}}', 'title' => '{{analytics.welcome.s2_title}}', 'text' => '{{analytics.welcome.s2_text}}',
       'quote' => '{{analytics.welcome.s2_quote}}',
       'points' => ['{{analytics.welcome.s2_p1}}', '{{analytics.welcome.s2_p2}}', '{{analytics.welcome.s2_p3}}']],
      ['consent' => true, 'when' => 'consent_undecided'],
      ['image' => 'extensions/analytics/assets/img/welcome/welcome-3.webp', 'image_alt' => '{{analytics.welcome.s3_img}}', 'title' => '{{analytics.welcome.s3_title}}', 'text' => '{{analytics.welcome.s3_text}}',
       'quote' => '{{analytics.welcome.s3_quote}}',
       'points' => ['{{analytics.welcome.s3_p1}}', '{{analytics.welcome.s3_p2}}', '{{analytics.welcome.s3_p3}}'],
       'button' => ['label' => '{{analytics.welcome.s3_button}}', 'href' => '/', 'target' => '_blank']],
    ]],
  ],

  '2026-10-24-update-consent' => [
    'for'    => 'updates',
    'since'  => '0.2.18',
    'wizard' => ['skip' => false, 'where' => 'update', 'steps' => [
      ['title' => '{{analytics.update.title}}', 'text' => '{{analytics.update.text}}',
       'points' => ['{{analytics.update.p1}}', '{{analytics.update.p2}}', '{{analytics.update.p3}}']],
      ['consent' => true, 'when' => 'consent_not_given'],
    ]],
  ],

  '2026-10-31-consent-v2' => [
    'until'  => '2027-04-30',
    'wizard' => ['skip' => false, 'where' => 'consent_v2', 'steps' => [
      ['consent' => true, 'upgrade' => true, 'when' => 'consent_text_old'],
    ]],
  ],

  '2026-11-01-consent-bar' => [
    'consent' => true,
    'notice'  => 'info',
    'again'   => 15,
    'order'   => 5,
  ],

  '2026-10-21-review' => [
    'notice'  => 'info',
    'days'    => [7, 14],
    'title'   => '{{analytics.notices.review_title}}',
    'text'    => '{{analytics.notices.review_text}}',
    'buttons' => [
      ['label' => '{{analytics.notices.review_go}}', 'href' => '{wporg_review}', 'target' => '_blank', 'primary' => true, 'done' => true],
      ['label' => '{{analytics.notices.review_later}}', 'dismiss' => true],
      ['label' => '{{analytics.notices.review_done}}', 'done' => true],
    ],
  ],
  '2026-10-21-support' => [
    'notice'  => 'info',
    'days'    => 15,
    'unless'  => ['2026-10-21-review'],
    'title'   => '{{analytics.notices.support_title}}',
    'text'    => '{{analytics.notices.support_text}}',
    'buttons' => [
      ['label' => '{{analytics.notices.support_go}}', 'href' => '{wporg_support}', 'target' => '_blank', 'primary' => true, 'done' => true],
      ['label' => '{{analytics.notices.review_go}}', 'href' => '{wporg_review}', 'target' => '_blank', 'done' => true],
    ],
  ],
];
