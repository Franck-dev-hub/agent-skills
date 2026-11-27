# Multica CLI

Every command takes `--output json`.
Pass `--workspace-id` when the profile names a workspace.

## Board

```bash
multica issue list --project <project-id> --output json \
  | jq -r '(.issues // .)[] | [.identifier, .status, .title, ([.blocked_by[]? | select(.closed | not) | .identifier] | join(","))] | @tsv'
multica issue timeline <key>
multica issue comment list <key> --output json
multica issue runs <key> --output json
```

## Create

```bash
multica issue create --project <project-id> --title "<title>" --status <status> \
  --description-file <file> --allow-external-file --blocked-by <key> --output json
multica issue label add <key> <label-id>
multica label list --output json
```

`--description-file` reads a path inside the current directory unless `--allow-external-file` is set.

## Change

```bash
multica issue update <key> --description-file <file> --description-base-revision <revision>
multica issue update <key> --blocked-by <key> --remove-blocked-by <key>
multica issue status <key> <status>
multica issue comment add <key> --content "<text>"
multica issue cancel-task <run-id>
multica issue run-messages <run-id> --issue <key> --output json
```

`--description-base-revision` comes from `multica issue get <key>` (`description_revision`): it refuses to overwrite a description changed in between.
A comment wakes the agent assigned to the issue.

## Workflow

```bash
multica project get <project-id> --output json | jq -r .workflow_id
multica workflow get <workflow-id> --output json | jq -r '.steps[].status_key'
```

The steps come in board order: the statuses between `ready` and `validated` are the issues being coded or checked.

## Runtime

```bash
multica runtime list --output json
multica daemon status
```
