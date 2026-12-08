<?php
/**
 * Database + mail settings.
 * Fill these in with your actual credentials before deploying.
 */
return [
    'host'    => '127.0.0.1',
    'port'    => 3306,
    'dbname'  => 'masterbaits',
    'user'    => 'root',
    'pass'    => '',
    'charset' => 'utf8mb4',

    /**
     * Outgoing email (verification + password-reset codes).
     *
     * driver:
     *   'smtp' -> send through an SMTP server (recommended; Gmail example below)
     *   'mail' -> PHP's built-in mail() (only works if your host has sendmail set up)
     *   'log'  -> don't send anything, write the email to api/mail-outbox.log
     *             (handy for testing on localhost before SMTP is set up)
     *
     * Gmail: turn on 2-Step Verification, create an "App password"
     * (Google Account > Security > App passwords) and use it as 'password'.
     * Use port 587 + 'tls' (STARTTLS), or port 465 + 'ssl'.
     */
    'mail' => [
        'driver'     => 'smtp',
        'host'       => 'smtp.gmail.com',
        'port'       => 587,
        'encryption' => 'tls',                   // 'tls' | 'ssl' | ''
        'username'   => 'isiahmiguelfromyt@gmail.com',
        'password'   => 'srirqgnkcumpyvyh',
        'from_email' => 'isiahmiguelfromyt@gmail.com',
        'from_name'  => "Master Bait's Tackle",
    ],

    // Minutes a verification / reset code stays valid.
    'code_ttl_minutes' => 10,

    // Online payments with PayMongo (dashboard.paymongo.com > Developers). Start in TEST mode.
    'paymongo' => [
        'enabled'         => true,                  // turn on after pasting your keys
        'secret_key'      => 'sk_test_mPkp7qmC6PxuRwjLscRnzmaw', // never put this in a web page
        'webhook_secret'  => 'whsk_xxxxxxxxxxxx',    // from the webhook you create in the dashboard
        'methods'         => ['gcash', 'paymaya', 'card', 'qrph'],
        'cod_enabled'     => true,                   // keep Cash on Delivery as an option
        'pending_minutes' => 30,                     // unpaid online orders are cancelled after this
        'site_url'        => '',                     // e.g. 'https://yourshop.com' (blank = detect automatically)
        // 'verify_ssl'   => false,                  // only if localhost fails with an SSL certificate error
    ],
];
