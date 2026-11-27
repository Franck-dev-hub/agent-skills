# Local profile

`~/.claude/multica.local.md` is private and never versioned.
Each `# Profile:` section applies to the repos whose `origin` URL contains one of its `Remote:` patterns.
The first match wins.

```markdown
# Profile: work

Remote: `gitlab.com:acme/shop`.

## Multica

Project: `<project-id>`.
Statuses: spec `spec`, spec to validate `spec_to_validate`, ready `ready`, review `in_review`, validated `validated`,
done `done`, human task `todo`.
Cost threshold: 5 $ per issue.
Spec format: `/path/to/tooling/agents/spec.md`.

## Code

Review folder: `/path/to/shop.feature-<ticket-id>-<slug>`.
Work branch: `feature/<ticket-id>-<slug>`.
Sync marker: `/tmp/shop-sync.head`.
Validation timer: `multica-validate.timer`.
Usage script: `castor --castor-file /path/to/tooling/castor.php multica:usage <project-id>`.
Watch script: `castor --castor-file /path/to/tooling/castor.php multica:watch <project slug>`.

## Delivery

Tracker: redmine.
Commit reference: `#<ticket-id>`.
Merge request target: `develop`.
Reviewer: `<username>`.
Plan folder: `docs/plans`.
```
