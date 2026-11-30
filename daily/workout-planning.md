# Workout counts and muscle mapping

The planner accepts an exercise count from 1 to 12 independently of light, regular or intense effort. Recovery constraints can still produce a shorter session, run or rest recommendation. Saved plans remain separate from completed activity.

During a lifting session, increase **Total exercises**, then choose **Add N exercises**. The model sees the current plan, completed training, recent history, fixed sessions and available equipment. It returns only additional movements. The server rejects duplicates, unexpected counts and concurrent exercise-list changes. Existing prescriptions and all saved exercise notes remain intact. The browser also keeps unfinished set drafts when it loads the additions.

OpenRouter note parsing includes muscle IDs in the same response as the workout; no separate model call is needed. The set logger resolves a previously unseen exercise name once and saves the association in `daily_exercise_muscles`. That cache enriches calendar and day responses without reparsing history. Known name rules remain available as a fallback. External processor installations can supply the optional `muscles` array using the IDs returned by `dailyMuscleIds()`.

Only supported muscle IDs are accepted. Mappings describe major movement targets and meaningful loaded secondary movement, not measured fatigue. Ambiguous movements can remain unmapped. Public reads never trigger a model request.
