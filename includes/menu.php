<?php
// includes/menu.php — every feature, and who can open it. The top bar and the home page read this list.
$C = 'Customer'; $T = 'Technician'; $A = 'Admin';
return [
    // code   file                  roles        icon                    title              description
    ['F2',  'f02_browse',        [$C, $A],     'bi-search',            'Find a technician', 'Browse services and certified technicians by type, price and rating.'],
    ['F3',  'f03_bookings',      [$C],         'bi-calendar-check',    'My bookings',       'Follow, cancel, pay for and review your bookings.'],
    ['F8',  'f08_monitor',       [$A],         'bi-clipboard-data',    'Monitor',           'See every booking and the audit log.'],
    ['F7',  'f07_jobs',          [$T],         'bi-tools',             'My jobs',           'Accept bookings and move each job forward.'],
    ['F6',  'f06_availability',  [$T],         'bi-calendar-week',     'Availability',      'Set the weekly hours customers can book.'],
    ['F9',  'f09_payments',      [$C],         'bi-cash-coin',         'Payments',          'Pay for completed jobs and see your receipts.'],
    ['F13', 'f13_earnings',      [$T, $A],     'bi-graph-up-arrow',    'Earnings',          'Monthly income and completed jobs.'],
    ['F10', 'f10_offers',        [$C, $T],     'bi-ticket-perforated', 'Offers',            'Vouchers from companies, discounts from individuals.'],
    ['F4',  'f04_reviews',       [$C, $T],     'bi-star',              'Reviews',           'Ratings for completed jobs.'],
    ['F11', 'f11_disputes',      [$C, $T, $A], 'bi-flag',              'Disputes',          'Report a problem with a booking and follow the outcome.'],
    ['F12', 'f12_notifications', [$C, $T, $A], 'bi-bell',              'Notifications',     'Booking, status, payment and dispute updates.'],
    ['F1',  'f01_customer',      [$C],         'bi-person',            'My account',        'Your details and saved addresses.'],
    ['F5',  'f05_technician',    [$T],         'bi-person-badge',      'My profile',        'Your services and certificates.'],
];
