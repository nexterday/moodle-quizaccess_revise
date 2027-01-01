# Revise before retry

A student who did badly in a quiz usually gets one thing before the next attempt: a waiting time. This quiz rule for Moodle replaces the wait with a short list of topics to look at again, each with its material.

**State: in development.** Teachers can connect topics with material, and students get their path. Messages, the page for staff, backup and the privacy functions follow.

## Requirements

Moodle 5.0 to 5.3 and PHP 8.2 to 8.4. No other plugin and no outside service.

## Install

Copy the folder to `mod/quiz/accessrule/revise` (`public/mod/quiz/accessrule/revise` from Moodle 5.1), then open the notifications page of the site administration.

## Pages

| You want to | Page |
|:--|:--|
| Test the plugin or trace a fault | [Test plan](docs/TEST_PLAN.md) |
| See what changed | [Changelog](CHANGELOG.md) |
| Update a site | [Upgrading](UPGRADING.md) |
| Change the code | [Contributing](CONTRIBUTING.md) |
| Report a security problem | [Security](SECURITY.md) |

GPL-3.0-or-later. Use at your own risk.
