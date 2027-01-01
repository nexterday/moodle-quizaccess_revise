# For administrators

## Settings of the site

Site administration, Plugins, Activity modules, Quiz, **Revise before retry**. The values there are the preset "As set for the whole site". A locked value holds in all quizzes at once, also in existing ones. Without a lock it is only the value a new quiz starts with.

The plugin does nothing in a quiz until a teacher switches it on.

## Rights

| Right | Who has it at first | What it allows |
|:--|:--|:--|
| `quizaccess/revise:manage` | Teacher, manager | Change topics, material and rules |
| `quizaccess/revise:viewreport` | Teacher, non-editing teacher, manager | See who revises which topics |
| `quizaccess/revise:exempt` | Teacher, non-editing teacher, manager | Let somebody start the next attempt without revising |

## Background work

Three tasks run once each when they are needed: a message after marking, a message about a topic that comes up again, and a look at how topics went in the next attempt. They need the normal cron of Moodle. Without cron the path of a student still works, only messages and the last column of the report are missing.

Both messages can be switched off or sent elsewhere under the notification settings of the site.

## If something goes wrong

A fault in this plugin never locks a student out: the next attempt opens, and the reason appears in the messages for developers when debugging is on.

To stop it in one quiz, untick **Revise before retry** there. Topics stay. To remove it from the site, uninstall it under Plugins overview; all its data is deleted.

## Data

| Stored | For how long |
|:--|:--|
| Path of a student after an attempt, with the sentence or answer of each check | As long as the attempt |
| Exemptions with their reason and who decided | Until taken back, or until the quiz, its attempts or the group are deleted |

All of it is part of the data requests of Moodle, for students and for staff. An export leaves out how a topic went in the next attempt while the quiz hides results. Nothing leaves the site.

The log of the course names three events: topics finished, somebody was let through, somebody is no longer let through. Reasons are not in the log.

## For authors of other plugins

A topic without material asks other plugins for some. Listen to the hook `\quizaccess_revise\hook\material_wanted`:

```php
// db/hooks.php
$callbacks = [[
    'hook' => \quizaccess_revise\hook\material_wanted::class,
    'callback' => [\local_example\offers::class, 'for_topic'],
]];

// classes/offers.php
public static function for_topic(\quizaccess_revise\hook\material_wanted $wanted): void {
    $cmid = self::find_page($wanted->courseid, $wanted->topic);
    if ($cmid) {
        $wanted->offer($cmid);
    }
}
```

The teacher sees at most three offers as suggestions and decides. An offer from another course, or one the teacher could not choose by hand, is left out.
