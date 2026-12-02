<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Ps14 Crawler',
    'description' => 'Crawls all URLs of the XML sitemaps to warm the page cache and reports errors.',
    'category' => 'services',
    'author' => 'Christian Pschorr',
    'author_email' => 'pschorr.christian@gmail.com',
    'author_company' => '',
    'state' => 'beta',
    'version' => '14.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '14.0.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'scheduler' => '14.0.0-14.99.99',
        ],
    ],
];
