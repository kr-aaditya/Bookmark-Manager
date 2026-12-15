<?php
function member_summary($now) {
    $today = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Asia/Kolkata'))->setTime(0, 0);
    $start = $today->modify('-6 days');
    $summary = account_query('SELECT COUNT(*) AS members,
        COUNT(CASE WHEN enabled=0 THEN 1 END) AS disabled,
        COUNT(CASE WHEN enabled=1 AND last_seen>=? THEN 1 END) AS recent,
        COUNT(CASE WHEN created>=? THEN 1 END) AS today
        FROM users WHERE id<>1', [$now - 300, $today->getTimestamp()])->fetch();

    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $day = $start->modify("+$i days");
        $days[$day->format('Y-m-d')] = ['label' => $day->format('j M'), 'count' => 0];
    }
    $counts = account_query("SELECT DATE(DATE_ADD('1970-01-01 00:00:00', INTERVAL created + 19800 SECOND)) AS day, COUNT(*) AS total
        FROM users WHERE id<>1 AND created>=? GROUP BY day", [$start->getTimestamp()]);
    foreach ($counts as $row) {
        if (isset($days[$row['day']])) $days[$row['day']]['count'] = (int)$row['total'];
    }
    $summary['days'] = array_values($days);
    $summary['updated'] = (new DateTimeImmutable('@' . $now))->setTimezone($today->getTimezone())->format('H:i:s');
    return $summary;
}
