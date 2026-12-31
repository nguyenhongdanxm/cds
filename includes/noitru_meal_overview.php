<?php
/** Số suất theo ngày, dùng chung cho Tổng hợp bữa ăn và Hồ sơ bữa ăn. */
function nt_meal_day_overview($date, array $students) {
    $mealMap = noitru_meals_for_date($date);
    $effectiveContext = noitru_meal_effective_student_context();
    $reports = noitru_meal_reports_for_date($date);
    $reportMap = [];
    foreach ($reports as $report) $reportMap[($report['class_name'] ?? '') . '|' . ($report['meal'] ?? '')] = $report;
    $classes = [];
    foreach ($students as $student) {
        $class = trim($student['class_name'] ?? '') ?: '(Chưa lớp)';
        $classes[$class][] = $student;
    }
    uksort($classes, 'csdl_compare_class_names');
    $result = ['classes'=>$classes, 'meals'=>[]];
    foreach (['sang','trua','toi'] as $meal) {
        $state = noitru_meal_state($date, $meal);
        $info = ['state'=>$state['status'] ?? 'open', 'reported'=>[], 'missing'=>[], 'eat'=>0, 'absent'=>0, 'total'=>0, 'groups'=>[], 'absent_students'=>[]];
        foreach ($classes as $class=>$classStudents) {
            $report = $reportMap[$class . '|' . $meal] ?? null;
            if (!$report) {
                $info['missing'][] = $class;
                continue;
            }
            $info['reported'][$class] = $report;
            $reportStudents = !empty($report['student_snapshot']) && is_array($report['student_snapshot'])
                ? $report['student_snapshot'] : $classStudents;
            $rosterIds=array_fill_keys(array_column($reportStudents,'id'),true);foreach($classStudents as $member)if(!empty($member['class_history'])&&!isset($rosterIds[$member['id']]))$reportStudents[]=$member;
            foreach ($reportStudents as $student) {
                $studentId = (string)($student['id'] ?? '');
                $effectiveStudent = $effectiveContext['students'][$studentId] ?? $student;
                if (!$effectiveStudent || !noitru_student_is_active_on_date($effectiveStudent, $date)) continue;
                if(!empty($effectiveStudent['class_history'])&&!csdl_student_in_class_on($effectiveStudent,$class,$date))continue;
                $value = $mealMap[$studentId][$meal] ?? 'no';
                $info['total']++;
                if ($value !== 'yes') {
                    $info['absent']++;
                    $info['absent_students'][] = ['name'=>$student['name'] ?? '', 'class'=>$class, 'group'=>$student['meal_group'] ?? ''];
                } else {
                    $info['eat']++;
                    $group = trim($student['meal_group'] ?? '') ?: '(Chưa mâm)';
                    $info['groups'][$group] = ($info['groups'][$group] ?? 0) + 1;
                }
            }
            /* Dùng đúng cùng nguồn đếm với Gạo và Excel, kể cả sau khi mở/sửa/chốt lại. */
            $effective = noitru_meal_report_effective_counts($report, $date, $meal, $mealMap);
            $actualTotal = 0;
            $actualEat = 0;
            foreach ($reportStudents as $student) {
                $studentId = (string)($student['id'] ?? '');
                $effectiveStudent = $effectiveContext['students'][$studentId] ?? $student;
                if (!$effectiveStudent || !noitru_student_is_active_on_date($effectiveStudent, $date)) continue;
                $actualTotal++;
                if (($mealMap[$studentId][$meal] ?? '') === 'yes') $actualEat++;
            }
            $info['total'] += $effective['total'] - $actualTotal;
            $info['eat'] += $effective['eat'] - $actualEat;
            $info['absent'] += $effective['absent'] - ($actualTotal - $actualEat);
        }
        if ($info['state'] === 'off') {
            $info['eat'] = 0;
            $info['absent'] = $info['total'];
            $info['groups'] = [];
        }
        ksort($info['groups'], SORT_NATURAL);
        $result['meals'][$meal] = $info;
    }
    return $result;
}
