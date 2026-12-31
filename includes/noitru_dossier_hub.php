<?php
require_once __DIR__ . '/noitru_bep_module.php';
require_once __DIR__ . '/noitru_meal_settlement.php';
require_once __DIR__ . '/noitru_food_ledger.php';

function nt_hub_month($value, string $today): string {
    return is_string($value) && preg_match('/^(?:20[0-9]{2}|2100)-(?:0[1-9]|1[0-2])$/D', $value)
        ? $value : substr($today, 0, 7);
}

function nt_hub_url(string $tab, array $params = []): string {
    // Báo ăn, tổng hợp và gạo vẫn mở ở trang đang vận hành.
    $live = in_array($tab, ['meals'], true) || ($tab === 'meal_summary' && !isset($params['meal_settings']) && !isset($params['export']))
        || ($tab === 'menu' && !isset($params['export'])) || ($tab === 'rice' && !isset($params['export']));
    return BASE_URL . ($live ? 'noitru.php?' : 'noitru_bep.php?') . http_build_query(['tab'=>$tab] + $params);
}

function nt_hub_read(string $section, callable $callback) {
    try {
        return $callback();
    } catch (Throwable $error) {
        error_log('Hồ sơ bữa ăn (' . $section . '): ' . get_class($error) . ' ' . $error->getCode());
        return null;
    }
}

function nt_hub_meals(array $context): array {
    $counts = ['sang'=>0, 'trua'=>0, 'toi'=>0];
    $days = $locked = $open = $legacy = [];
    foreach ($context['reports'] as $reports) {
        foreach ($reports as $date=>$day) {
            foreach ($day as $meal=>$report) {
                $count = count($report['eaters']) + (int)$report['legacy'];
                $state = $context['states'][$date][$meal] ?? 'open';
                if (!isset($counts[$meal]) || $state === 'off') continue;
                $counts[$meal] += $count;
                $days[$date] = true;
                if ((int)$report['legacy'] > 0) $legacy[$date.'|'.$meal] = true;
                if ($count === 0) continue;
                if ($state === 'locked') $locked[$date.'|'.$meal] = true;
                else $open[$date.'|'.$meal] = true;
            }
        }
    }
    return ['counts'=>$counts, 'days'=>count($days), 'locked'=>$locked, 'open'=>count($open), 'legacy'=>count($legacy)];
}

function nt_hub_food(array $lines, array $locked): array {
    $documents = array_fill_keys(array_keys(nt_food_document_kinds()), []);
    $portionDates = $linked = $unlinked = [];
    foreach ($lines as $line) {
        $kind = $line['kind'];
        if (!isset($documents[$kind])) continue;
        $documents[$kind][(int)$line['id']] = true;
        if ($kind !== 'issue') continue;
        if (in_array($line['meal'], ['sang','trua','toi'], true)) {
            $date = $line['document_date'];
            $portionDates[$date] = true;
            $linked[$date.'|'.$line['meal']] = true;
        } else {
            $unlinked[(int)$line['id']] = true;
        }
    }
    $missing = array_keys(array_diff_key($locked, $linked));
    sort($missing);
    $dates = array_keys($portionDates);
    sort($dates);
    return ['documents'=>array_map('count',$documents), 'portion_dates'=>$dates,
        'linked'=>count($linked), 'unlinked'=>count($unlinked), 'missing'=>$missing];
}

function nt_hub_menu_weeks(array $menus, string $from, string $to): array {
    $weeks = [];
    foreach ($menus as $menu) {
        $week = (string)($menu['week_start'] ?? '');
        if (!csdl_class_date($week) || $week > $to || date('Y-m-d',strtotime($week.' +6 days')) < $from) continue;
        foreach ($menu['meals'] ?? [] as $day) {
            foreach ((array)$day as $meal) {
                $dishes = implode(' ', array_map('strval',(array)$meal));
                if (trim($dishes) !== '') {
                    $weeks[$week] = $week;
                    continue 3;
                }
            }
        }
    }
    sort($weeks);
    return $weeks;
}

function nt_hub_rice(array $data, string $from, string $to): array {
    $counts = ['in'=>0, 'out'=>0];
    foreach ($data['transactions'] ?? [] as $row) {
        $date = (string)($row['date'] ?? '');
        if ($date < $from || $date > $to) continue;
        $counts[($row['type'] ?? '') === 'in' ? 'in' : 'out']++;
    }
    return $counts;
}

function nt_hub_has_archive(PDO $db, int $version): bool {
    $stmt = $db->prepare('SELECT 1 FROM cds_noitru_dossier_archive WHERE settlement_id=?');
    $stmt->execute([$version]);
    return $stmt->fetchColumn() !== false;
}
