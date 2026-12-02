<?php

function cds_tw_skill_groups(): array
{
    return [
        'chung' => 'Dùng chung',
        'can-bo' => 'Quản lý và văn thư',
        'giao-vien' => 'Giảng dạy và học liệu',
    ];
}

function cds_tw_builtin_skills(array $assistants): array
{
    $legal = ['tra-cuu-tri-thuc', 'cap-nhat-quy-dinh-nam-hoc'];
    $documentReview = ['the-thuc-van-ban-theo-nd30', 'tham-dinh-ho-so-day-hoc'];
    $lessonTasks = [
        'soan-ke-hoach-bai-day' => 'lesson',
        'day-hoc-phan-hoa' => 'differentiate',
        'ra-de-kiem-tra' => 'questions',
        'tron-de' => 'questions',
    ];
    $items = [];
    foreach (cds_tw_skill_groups() as $group => $label) {
        $contents = file_get_contents(__DIR__.'/trolyai_skills/'.$group.'.json');
        foreach (json_decode($contents, true, 512, JSON_THROW_ON_ERROR) as $skill) {
            $id = $skill['id'];
            $routes = match (true) {
                $id === 'the-thuc-van-ban-theo-nd30' => ['vanban' => 'standardize'],
                in_array($id, $legal, true) => ['phaply' => 'extract', 'vanban' => 'review'],
                in_array($id, $documentReview, true) => ['vanban' => 'review', 'phaply' => 'check'],
                $group === 'giao-vien' => ['dayhoc' => $lessonTasks[$id] ?? 'activity'],
                $group === 'can-bo' => ['vanban' => 'draft'],
                default => ['vanban' => 'summarize', 'dayhoc' => 'activity', 'phaply' => 'extract'],
            };
            $skill['group'] = $group;
            $skill['group_label'] = $label;
            $skill['assistant'] = '';
            $skill['task'] = '';
            foreach ($routes as $assistant => $task) {
                if (isset($assistants[$assistant]['task_labels'][$task])) {
                    $skill['assistant'] = $assistant;
                    $skill['task'] = $task;
                    break;
                }
            }
            $items[$id] = $skill;
        }
    }
    return $items;
}
