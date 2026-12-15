<?php

/*
|--------------------------------------------------------------------------
| Landing page sections
|--------------------------------------------------------------------------
|
| The single-page landing site is a list of sections. The hero (with the header)
| and the footer are fixed; every section below can be shown, hidden and reordered
| from the admin panel (landing_sections table, seeded from this file in this order).
|
| 'legacy' sections are the original blocks of landing/home.vue whose content is still
| edited on their own screen ('edit_url'). Other sections are edited by the generic
| editor from the definition here:
|
|   'fixed'          - always first on the page, so it is edited but not reordered or hidden
|   'standalone'     - not a block of the home page: texts for another page (apply forms),
|                      edited here but not reordered or hidden
|   'section_fields' - translatable heading fields of the section (title, subtitle)
|   'section_extra'  - more fields of the section; 'translatable' => false keeps one shared
|                      value (a link, a number) in the section settings instead of per language.
|                      'type': text (default), number, select ('options'), multiselect
|                      ('options_source' => 'zones'), image (one shared picture, stored in the
|                      section settings; needs 'translatable' => false), color (#rrggbb).
|   'item'           - repeatable items: 'fields' lists the inputs shown for an item
|                      (icon, image, value, link: shared; title, text: per language),
|                      'labels' renames those inputs, 'extra' adds per-language text fields,
|                      'max' caps how many items an admin can add.
|
| To add a section: add it here, build a renderer component and register it in
| landing/home.vue. A key with no row in the table is treated as active, placed last.
*/

return [

    'hero' => [
        'label' => 'Hero',
        'fixed' => true,
        'description' => 'Headline, buttons and the phone mockup at the top of the page, under the header.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'cta_primary' => ['label' => 'Main button label (opens the module launcher)', 'translatable' => true],
            'cta_vendor' => ['label' => 'Vendor button label', 'translatable' => true],
            'vendor_url' => ['label' => 'Vendor button link (leave empty to hide the button)', 'translatable' => false],
            'cta_rider' => ['label' => 'Delivery partner button label', 'translatable' => true],
            'rider_url' => ['label' => 'Delivery partner button link (leave empty to hide the button)', 'translatable' => false],
            'screen_style' => [
                'label' => 'Screen images',
                'translatable' => false,
                'type' => 'select',
                'options' => [
                    'frame' => 'Plain screenshots (shown inside a phone frame)',
                    'mockup' => 'Images that already include a phone (shown as they are)',
                ],
            ],
        ],
        'item' => [
            'label' => 'App screen',
            'max' => 6,
            'fields' => ['image'],
        ],
    ],

    'modules' => [
        'label' => 'Modules',
        'legacy' => true,
        'edit_url' => '/landing-modules',
        'description' => 'Module cards or tabs. Cards, steps and order are edited under Landing Modules.',
    ],


    'features' => [
        'label' => 'Features',
        'description' => 'Short icon cards, such as trusted, secure payment or live tracking.',
        'section_fields' => ['title', 'subtitle'],
        'item' => [
            'label' => 'Feature',
            'max' => 8,
            'fields' => ['icon', 'title', 'text'],
            'defaults' => ['icon' => 'ri-shield-check-line'],
        ],
    ],

    'advantages' => [
        'label' => 'Advantages',
        'legacy' => true,
        'edit_url' => '/single-landing-page',
        'description' => 'Advantage boxes. Edited in the Single Landing Page form.',
    ],

    'why_us' => [
        'label' => 'Why choose us',
        'description' => 'Four reasons to pick your service, around a phone picture. Keep it about what customers get.',
        'section_fields' => ['title'],
        'section_extra' => [
            'why_image' => ['label' => 'Phone picture (optional, shown in the middle)', 'translatable' => false, 'type' => 'image'],
        ],
        'item' => [
            'label' => 'Reason',
            'max' => 6,
            'fields' => ['title', 'text'],
            'labels' => ['title' => 'Reason', 'text' => 'Description'],
        ],
    ],

    'zones' => [
        'label' => 'Delivery zones',
        'description' => 'Zone names from your zones, with a "check my area" button. Hidden while there are fewer zones than the minimum below.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'min_zones' => ['label' => 'Show the section from this many zones', 'translatable' => false, 'type' => 'number'],
            'zone_ids' => ['label' => 'Zones to show (none ticked shows all active zones)', 'translatable' => false, 'type' => 'multiselect', 'options_source' => 'zones'],
            'check_label' => ['label' => 'Check button label', 'translatable' => true],
            'covered_text' => ['label' => 'Message when the location is covered', 'translatable' => true],
            'not_covered_text' => ['label' => 'Message when the location is not covered', 'translatable' => true],
            'locate_error_text' => ['label' => 'Message when the location cannot be read', 'translatable' => true],
        ],
    ],

    'stats' => [
        'label' => 'Stats counters',
        'description' => 'Numbers such as customers, stores and riders. Values are typed in, not counted.',
        'section_fields' => ['title', 'subtitle'],
        'item' => [
            'label' => 'Counter',
            'max' => 8,
            'fields' => ['icon', 'value', 'title'],
            'defaults' => ['icon' => 'ri-bar-chart-2-line'],
        ],
    ],


    'referral' => [
        'label' => 'Referral banner',
        'description' => 'Invite friends and earn. Shown only while user or driver referral is switched on in the referral settings.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'cta_label' => ['label' => 'Button label', 'translatable' => true],
            'cta_url' => ['label' => 'Button link (leave empty to hide the button)', 'translatable' => false],
        ],
    ],

    'earn' => [
        'label' => 'Earn with us',
        'description' => 'Invitation for sellers (first card) and delivery partners (second card), with web apply and app store buttons.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'apply_label' => ['label' => 'Web apply button label', 'translatable' => true],
            'vendor_android' => ['label' => 'Seller app: Google Play link', 'translatable' => false],
            'vendor_ios' => ['label' => 'Seller app: App Store link', 'translatable' => false],
            'rider_android' => ['label' => 'Delivery partner app: Google Play link', 'translatable' => false],
            'rider_ios' => ['label' => 'Delivery partner app: App Store link', 'translatable' => false],
        ],
        'item' => [
            'label' => 'Card',
            'max' => 2,
            'fields' => ['icon', 'title', 'text', 'link'],
            'labels' => ['link' => 'Web apply link (leave empty to hide the apply button)'],
            'defaults' => ['icon' => 'ri-store-2-line'],
        ],
    ],

    'about' => [
        'label' => 'About us',
        'description' => 'Who you are: a picture, a short story and a few highlights.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'eyebrow' => ['label' => 'Small label above the heading', 'translatable' => true],
            'cta_label' => ['label' => 'Button label (links to the contact section; leave empty to hide)', 'translatable' => true],
            'about_image' => ['label' => 'Picture', 'translatable' => false, 'type' => 'image'],
        ],
        'item' => [
            'label' => 'Highlight',
            'max' => 6,
            'fields' => ['icon', 'title', 'text'],
            'defaults' => ['icon' => 'ri-checkbox-circle-line'],
        ],
    ],

    'testimonials' => [
        'label' => 'Testimonials',
        'description' => 'What customers, sellers and delivery partners say.',
        'section_fields' => ['title', 'subtitle'],
        'item' => [
            'label' => 'Testimonial',
            'max' => 8,
            'fields' => ['image', 'value', 'title', 'text'],
            'labels' => ['value' => 'Rating (1 to 5)', 'title' => 'Name', 'text' => 'Quote', 'image' => 'Photo'],
            'extra' => ['role' => ['label' => 'Role or company']],
            'defaults' => [],
        ],
    ],

    'faq' => [
        'label' => 'FAQ',
        'description' => 'Frequently asked questions, shown as an accordion.',
        'section_fields' => ['title', 'subtitle'],
        'item' => [
            'label' => 'Question',
            'max' => 12,
            'fields' => ['title', 'text'],
            'labels' => ['title' => 'Question', 'text' => 'Answer'],
        ],
    ],

    'apps' => [
        'label' => 'Download the apps',
        'description' => 'App store buttons for the customer app and the delivery partner app, with phone pictures beside them.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'user_label' => ['label' => 'Heading above the customer app buttons', 'translatable' => true],
            'user_ios' => ['label' => 'Customer app: App Store link', 'translatable' => false],
            'user_android' => ['label' => 'Customer app: Google Play link', 'translatable' => false],
            'driver_label' => ['label' => 'Heading above the delivery partner app buttons', 'translatable' => true],
            'driver_ios' => ['label' => 'Delivery partner app: App Store link', 'translatable' => false],
            'driver_android' => ['label' => 'Delivery partner app: Google Play link', 'translatable' => false],
            'image_main' => ['label' => 'Large phone picture', 'translatable' => false, 'type' => 'image'],
            'image_second' => ['label' => 'Second phone picture (optional)', 'translatable' => false, 'type' => 'image'],
        ],
    ],

    'contact' => [
        'label' => 'Contact',
        'description' => 'How to reach you, plus the message form. Messages are emailed to MAIL_FROM_ADDRESS and kept in the database.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'phone' => ['label' => 'Phone number', 'translatable' => false],
            'email' => ['label' => 'Email address', 'translatable' => false],
            'website' => ['label' => 'Website (full link)', 'translatable' => false],
            'address' => ['label' => 'Address', 'translatable' => true],
            'hours' => ['label' => 'Opening hours (optional)', 'translatable' => true],
            'address_label' => ['label' => 'Label: address', 'translatable' => true],
            'phone_label' => ['label' => 'Label: phone', 'translatable' => true],
            'email_label' => ['label' => 'Label: email', 'translatable' => true],
            'website_label' => ['label' => 'Label: website', 'translatable' => true],
            'hours_label' => ['label' => 'Label: opening hours', 'translatable' => true],
            'form_title' => ['label' => 'Form heading', 'translatable' => true],
            'name_placeholder' => ['label' => 'Form: name placeholder', 'translatable' => true],
            'email_placeholder' => ['label' => 'Form: email placeholder', 'translatable' => true],
            'subject_placeholder' => ['label' => 'Form: subject placeholder', 'translatable' => true],
            'message_placeholder' => ['label' => 'Form: message placeholder', 'translatable' => true],
            'send_label' => ['label' => 'Form: send button label', 'translatable' => true],
            'success_text' => ['label' => 'Form: message after sending', 'translatable' => true],
            'error_text' => ['label' => 'Form: message when sending fails', 'translatable' => true],
            'required_text' => ['label' => 'Form: message for missing fields', 'translatable' => true],
        ],
    ],

    'newsletter' => [
        'label' => 'Newsletter signup',
        'description' => 'Email signup. Subscribers are listed under Newsletter in the CMS menu.',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'placeholder' => ['label' => 'Email field placeholder', 'translatable' => true],
            'button_label' => ['label' => 'Button label', 'translatable' => true],
            'success_text' => ['label' => 'Message after subscribing', 'translatable' => true],
            'invalid_text' => ['label' => 'Message for an invalid email', 'translatable' => true],
        ],
    ],

    'apply_form' => [
        'label' => 'Apply forms: shared texts',
        'standalone' => true,
        'description' => 'Field labels and messages shared by the seller and delivery partner application forms.',
        'section_extra' => [
            'name_label' => ['label' => 'Full name label', 'translatable' => true],
            'phone_label' => ['label' => 'Phone label', 'translatable' => true],
            'email_label' => ['label' => 'Email label', 'translatable' => true],
            'city_label' => ['label' => 'City or area label', 'translatable' => true],
            'module_label' => ['label' => 'Module label (seller form)', 'translatable' => true],
            'message_label' => ['label' => 'Message label', 'translatable' => true],
            'submit_label' => ['label' => 'Submit button label', 'translatable' => true],
            'success_title' => ['label' => 'Thank-you heading', 'translatable' => true],
            'success_text' => ['label' => 'Thank-you message', 'translatable' => true],
            'error_text' => ['label' => 'Error message', 'translatable' => true],
            'back_label' => ['label' => 'Back to home link label', 'translatable' => true],
        ],
    ],

    'apply_vendor' => [
        'label' => 'Apply form: seller',
        'standalone' => true,
        'description' => 'Heading of the seller application page (/apply/vendor).',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'business_label' => ['label' => 'Store name label', 'translatable' => true],
        ],
    ],

    'apply_rider' => [
        'label' => 'Apply form: delivery partner',
        'standalone' => true,
        'description' => 'Heading of the delivery partner application page (/apply/rider).',
        'section_fields' => ['title', 'subtitle'],
        'section_extra' => [
            'business_label' => ['label' => 'Vehicle label', 'translatable' => true],
        ],
    ],

    'seo' => [
        'label' => 'Search and sharing (SEO)',
        'standalone' => true,
        'description' => 'Default page title, description and share image used by search engines and when the site is shared on social media. Legal and apply pages use their own title.',
        'section_fields' => ['title', 'subtitle'],
        'item' => [
            'label' => 'Share image',
            'max' => 1,
            'fields' => ['image'],
            'labels' => ['image' => 'Share image (about 1200 x 630 px)'],
        ],
    ],

    'theme' => [
        'label' => 'Theme colours',
        'standalone' => true,
        'description' => 'The brand colours used across the landing pages. Header and footer colours are set under Header & Footer.',
        'section_extra' => [
            'primary' => ['label' => 'Primary colour (buttons, icons, highlights)', 'translatable' => false, 'type' => 'color'],
            'secondary' => ['label' => 'Secondary colour (warm accents and banners)', 'translatable' => false, 'type' => 'color'],
            'accent' => ['label' => 'Accent colour (stars, small badges)', 'translatable' => false, 'type' => 'color'],
        ],
    ],

];
