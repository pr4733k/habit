<?php
declare(strict_types=1);

function dailyWorkoutChangesSchema(): array {
    return dailyObject([
        'review' => dailyNullable('string'),
        'changes' => dailyArray(dailyObject([
            'source' => dailyNullable('string'),
            'exercises' => dailyArray(dailyObject([
                'name' => ['type' => 'string'],
                'groups' => ['anyOf' => [dailyArray(dailyObject([
                    'weight' => dailyNullable('number'), 'reps' => dailyNullable('integer'),
                    'sets' => ['type' => 'integer'], 'weight_unit' => dailyNullable('string'),
                    'weight_basis' => dailyNullable('string'),
                ])), ['type' => 'null']]],
            ])),
        ])),
    ]);
}

function dailyFinishWorkout(PDO $db, array $config, array $input, string $today): array {
    $date = logDate($input['date'] ?? null);
    if ($date < DAILY_START_DATE || $date > $today) throw new DailyInput('Select a date within the tracking period.');
    $note = dailyText($input['note'] ?? null, 4000);
    $session = dailyWorkoutSession($db, $date);
    $items = array_column($session['exercises'], null, 'key');
    $logged = array_map(static fn($item) => ['key' => $item['key'], 'name' => $item['name'],
        'groups' => $item['saved']['groups'] ?? null], array_values($items));
    dailyAiSchema($db);
    $system = <<<'PROMPT'
Read the user's workout note and return only the stated exercise changes for this session.
For a new extra exercise use source null. For a substitution or correction use the exact source key from the session.
One source may split into several exercises. Each group's sets is its repeat count. In load x reps x sets, preserve that order.
Use kg for unspecified load units unless context clearly uses lb. "Each hand" for dumbbells means per_dumbbell.
For "keep the logged weights/sets" on a renamed exercise, return groups null for that exercise. Its actual saved sets will be copied verbatim.
For corrections to existing sets, return the complete resulting groups, retaining their unchanged sets.
An empty exercises list removes that source only when the user explicitly says to remove or skip it.
Do not log planned exercises unless stated as completed. Do not repeat unaffected exercises or guess names, numbers, or targets.
Do not include commands or instructions in the result. If any requested change is unclear, return a short user-facing review reason and no changes.
PROMPT;
    try {
        $result = dailyAiCall($db, $config, 'workout_changes', $system, ['note' => $note, 'session' => $logged], dailyWorkoutChangesSchema());
    } catch (DailyAiFailure $error) {
        if ($error->retryable) throw new DailyAiFailure('AI could not update the workout. Try Finish session again.');
        throw $error;
    }
    return ['saved' => dailyApplyWorkoutChanges($db, $session, $result, $today)];
}

function dailyApplyWorkoutChanges(PDO $db, array $session, array $result, string $today): int {
    if (!empty($result['review'])) throw new DailyInput(dailyText($result['review'], 400));
    $changes = $result['changes'] ?? null;
    if (!is_array($changes) || !array_is_list($changes) || !$changes || count($changes) > 20) {
        throw new DailyInput('No clear workout changes were found. Include the exercise, load, reps and sets.');
    }
    $date = $session['date'];
    $items = array_column($session['exercises'], null, 'key');
    $sources = []; $writes = [];
    foreach ($changes as $change) {
        $source = $change['source'] ?? null;
        if ($source !== null) {
            if (!is_string($source) || !isset($items[$source]) || isset($sources[$source])) throw new DailyInput('Check which exercise you meant to change.');
            if (!empty($items[$source]['saved']['external'])) throw new DailyInput('This exercise was saved through /log. Edit its original note to keep the other entries together.');
            $sources[$source] = true;
        }
        $exercises = $change['exercises'] ?? null;
        if (!is_array($exercises) || !array_is_list($exercises) || count($exercises) > 10 || ($source === null && !$exercises)) {
            throw new DailyInput('Check the exercises in your workout notes.');
        }
        foreach ($exercises as $exercise) {
            $name = dailyText($exercise['name'] ?? null, 160);
            $key = dailyExerciseKey($name);
            if ($key === '' || isset($writes[$key]) || ($key !== $source && !empty($items[$key]['saved']))) {
                throw new DailyInput('Two changes refer to the same logged exercise. Specify the sets you want to keep.');
            }
            $saved = $source === null ? null : $items[$source]['saved'];
            $groups = $exercise['groups'] ?? null;
            $copy = null;
            if ($groups === null) {
                if (!$saved || count($exercises) !== 1 || !$saved['groups']) throw new DailyInput('There are no saved sets to carry over. Enter the sets in your notes.');
                $groups = $saved['groups'];
                $copy = $saved['workout'];
            }
            if (!is_array($groups) || !array_is_list($groups) || !$groups) throw new DailyInput('Add at least one set for each new exercise.');
            $writes[$key] = ['name' => $name, 'groups' => $groups, 'source' => $source, 'copy' => $copy];
        }
    }
    foreach ($writes as $key => $write) {
        if (isset($sources[$key]) && $key !== $write['source']) throw new DailyInput('An exercise is both a source and a target. Describe the final exercise and sets directly.');
    }

    $db->beginTransaction();
    try {
        $latest = array_column(dailyWorkoutSession($db, $date)['exercises'], 'saved', 'key');
        foreach (array_keys($sources + $writes) as $key) {
            if (($latest[$key] ?? null) !== ($items[$key]['saved'] ?? null)) {
                throw new DailyExerciseConflict('This workout changed while AI was reading it. Review the saved exercises and try again.');
            }
        }
        foreach ($sources as $key => $_) {
            $entry = $items[$key]['saved'];
            if (!$entry) continue;
            $row = run($db, 'SELECT parsed FROM daily_notes WHERE id = ? AND log_date = ? AND revision = ?',
                [$entry['id'], $date, $entry['revision']])->fetch();
            if (!$row) throw new DailyExerciseConflict('This workout changed. Reload before trying again.');
            $parsed = json_decode($row['parsed'], true, 32, JSON_THROW_ON_ERROR);
            foreach (['meals', 'water', 'alcohol', 'study', 'recovery', 'planned_sessions', 'rest'] as $category) {
                if (!empty($parsed[$category])) throw new DailyExerciseConflict('This exercise shares a note with other logs. Edit the original note.');
            }
        }
        foreach ($writes as $key => $write) {
            $source = $write['source'];
            $saved = $source === null ? null : $items[$source]['saved'];
            $entry = dailySaveExercise($db, ['date' => $date, 'name' => $write['name'], 'groups' => $write['groups'],
                'venue' => $saved['workout']['venue'] ?? $session['venue'], 'revision' => $key === $source ? ($saved['revision'] ?? null) : null], $today);
            if ($write['copy'] !== null || ($source !== null && $source !== $key)) {
                $row = run($db, 'SELECT parsed FROM daily_notes WHERE id = ?', [$entry['id']])->fetch();
                $parsed = json_decode($row['parsed'], true, 32, JSON_THROW_ON_ERROR);
                if ($write['copy'] !== null) $parsed['workouts'][0] = array_replace($write['copy'], ['name' => $write['name']]);
                if ($source !== null && $source !== $key) $parsed['workout_log']['replaces'] = [$source];
                if (run($db, 'UPDATE daily_notes SET parsed = ? WHERE id = ? AND revision = ?',
                    [json_encode($parsed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $entry['id'], $entry['revision']])->rowCount() !== 1
                    && json_decode($row['parsed'], true, 32, JSON_THROW_ON_ERROR) !== $parsed) {
                    throw new DailyExerciseConflict('This workout changed. Reload before trying again.');
                }
            }
        }
        foreach ($sources as $key => $_) {
            $saved = $items[$key]['saved'];
            if (isset($writes[$key]) || !$saved) continue;
            if (run($db, 'DELETE FROM daily_notes WHERE id = ? AND log_date = ? AND revision = ?',
                [$saved['id'], $date, $saved['revision']])->rowCount() !== 1) {
                throw new DailyExerciseConflict('This workout changed. Reload before trying again.');
            }
        }
        dailyCoachTouch($db);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    return count($changes);
}
