<?php

// FAISAL wants "EDIT" instead of "সম্পাদন করুন". The save button says SAVE (it saves, it does not open editing).
return [
    'title' => ':label EDIT',
    'breadcrumb' => 'EDIT',
    'form' => [
        'actions' => [
            'save' => [
                'label' => 'SAVE',
            ],
        ],
    ],
    'content' => [
        'tab' => [
            'label' => 'EDIT',
        ],
    ],
    'notifications' => [
        'saved' => [
            'title' => 'সেভ হয়েছে',
        ],
    ],
];
