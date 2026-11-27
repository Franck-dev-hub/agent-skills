---
name: commit-message
description: Use when writing or suggesting a git commit message, or when splitting a mixed diff into several ordered commits, before running git commit. Covers the [Type] format, ticket IDs, and commit split plans.
---

# Suggest Commit Message

## Format

```
[Type] Short, clear message
```

With a tracked ticket:

```
[Type] #TICKET-ID Description
```

```git
[Feature] Add token validation on page load
[Fix] #8720 Fix guest checkout address validation error
```

## Types

| Type | Usage |
|---|---|
| **Feature** | New functionality |
| **Chore** | Maintenance with no behaviour change: tooling, CI, dependencies, config |
| **Fix** | Bug fix |
| **Hotfix** | Bug fix directly on a production branch |
| **Refactor** | Code restructuring, no functional change |
| **Doc** | Documentation only |
| **Test** | Adding or updating tests |
| **Style** | Formatting, no logic change |
| **Release** | Release branch commit (e.g. reverting WIP before a release) |

## Ticket ID

When work is tracked in an external system, the ticket ID must appear in both the branch name (`feature/9231-cancel-button`) and every commit message on that branch:

```git
[Feature] #9234 Add cancel button to order summary
```

The ticket ID ties history to its originating task without opening the tracker.
Only skip it for untracked work (internal chores, exploratory spikes).

## Message rules

- Start with a verb.
- Default to the shortest message that still says explicitly what changed.
- Describe *what* changed, not *how*.
- Max 70 characters, type and ticket ID included.
- Pick the type from the table above, don't invent new ones.

## Workflow

1. Run `git diff --staged` (or `git diff` if nothing staged): this diff is the required basis for the message. Never guess the message from the user's description of the change alone.
2. Check whether the diff holds more than one concern. If it does, run a *Commit series* (below) instead of steps 3-6.
3. Pick the Type that matches the change's nature, as shown in the diff.
4. Check if the branch name carries a ticket ID (`feature/1234-...`); if so, include `#1234`.
5. Compose one line following the rules above and present it to the user as a suggestion, with each file explained as in *Present every commit* (below).
6. Only run `git commit` if the user confirms that exact suggestion. If they ask for changes, revise and present again, do not commit until they explicitly approve.

## Commit series

Split when the diff mixes unrelated concerns: two distinct features, a fix plus a refactor, functional change plus reformatting. A single coherent change stays one commit, however many files it spans.

Order the commits so each one leaves the codebase working: dependencies first, callers after.

### 1. Write the series down

Append it to the plan the work came from. With no plan, propose a git-ignored folder of the project (check with `git check-ignore`), or a new `.gitignore` entry for a plans folder; that `.gitignore` edit joins the series' first commit. Structure:

1. A summary table: `#`, message, why (one per commit).
2. One section per commit, headed `### Commit N`, its message in code on the first line, holding:
   - `#### Code`: one `-` item per production file: its full path in code, ending with `\`, then its why on the next line.
   - `#### Tests`: the same for test files, with what each one checks.
   - A `⚠️` line per *commit check* that fails (below), if any.

```markdown
#### Code

- `src/Resolver/UniqueSlugResolver.php`\
  Skips the row itself and slugs already reserved in the batch, so no duplicate and no false `-1`.
```

Whys are the reviewer's conformity checklist: plain language, what the change does for the product or the reader, one line (three at most).

Show the summary table once in the chat, then every commit. Done when every file of the diff sits in exactly one commit; name any file left out and why.

### 2. Present every commit

Present all the commits in one message, in order, so the user reviews the series in one read.
For each: its exact message and any `⚠️` line, then each file's one-line why expanded into plain language, so the user learns from the review: what the file did before, what it does now, the problem this solves, the trap it avoids, and for a test, what it checks; a short list per file, grouped when files share one why.
Never paste the diff: the user reads it in their IDE.
Then wait: the user approves the whole series, or names the commits to approve and those to revise.
For each approved commit, in order: stage exactly its files, commit, report the hash.
A requested change: revise that commit, re-present it, wait again.
Done when the working tree holds nothing the series planned.

### Commit checks

Checks at commit scope only; code quality and spec conformity belong to code review.

- **Off-topic file**: a file the message does not cover, or that belongs to another commit.
- **Off-topic line**: a hunk the message does not cover, often an IDE reformat.
- **Not green alone**: the commit only compiles or passes its tests with a later commit.
- **Leftover**: debug call, temporary, generated or local-only file.
- **Message drift**: the message promises more, or other, than the diff.

### Staging rules

- Start from an empty index: `git restore --staged .` if something is already staged.
- List file paths explicitly, never globs or `git add .`.
- To split a file *within itself*, pipe the `git add -p` answers: `printf 's\ny\nn\n' | git add -p <file>` (`s` split, `y` stage, `n` skip, one answer per hunk in order). Read `git diff <file>` first: `s` only splits where unchanged lines separate the changes; `git add <file>` stages the whole file.
- An untracked file is one hunk that `add -p` cannot split. Stage a trimmed copy without touching the working tree: `git update-index --add --cacheinfo 100644,"$(sed '<from>,<to>d' <file> | git hash-object -w --stdin)",<file>`; a later commit's `git add <file>` brings the rest.
- Dry run: before the first commit, replay the whole series on a throwaway index (`cp .git/index /tmp/x.index; GIT_INDEX_FILE=/tmp/x.index …`) and keep each commit's `git diff --cached --numstat`.
- After staging commit N, its `git diff --cached --numstat` must equal the dry run's; a gap means a file changed since, often an IDE reformat: unstage, show the extra hunk, ask before going on.
