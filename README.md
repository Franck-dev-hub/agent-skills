# franck-dev-skills

Agent marketplace hosting personal skills.

| Object      | Name                  |
|-------------|-----------------------|
| Marketplace | `franck-dev-skills`   |
| Plugin      | `franck-dev-skills`   |

## Skills

| Skill             | Purpose                                                                                       |
|-------------------|-----------------------------------------------------------------------------------------------|
| `commit-message`  | Suggest a `[Type] Description` commit message from the staged diff                            |
| `condense`        | Cut Markdown to the essentials, or losslessly, and clean code comments                        |
| `create-issue`    | Create single-layer tracked issues on GitHub or GitLab                                        |
| `dev-spec`        | Turn a bug or feature request into a technical spec                                           |
| `domain-modeling` | Build the domain glossary and ADRs; copied from mattpocock-skills                             |
| `grilling`        | Interview the user until a plan reaches a shared understanding; copied from mattpocock-skills |
| `multica`         | Plan tickets as Multica issues, follow the board, open the merge requests of validated issues |
| `obsidian-note`   | Write or review Obsidian notes following vault conventions                                    |
| `skill-reviewer`  | Review a skill against the Agent Skills spec and authoring practices                          |
| `ticket`          | Drive a ticket from branch to merged PR or MR, or resume it                                   |
| `ticket-wave`     | Run several tickets in parallel, one Claude Code session per ticket in its own worktree       |


## Agents

| Agent                | Purpose                                                        |
|----------------------|----------------------------------------------------------------|
| `ticket-check`       | Run a lint or maintenance skill for `ticket`, return a report  |
| `ticket-review`      | Run review, e2e or comment pass for `ticket`, return a report  |
| `ticket-implement`   | Implement one plan task for `ticket`, with its tests           |
| `ticket-investigate` | Run `dev-spec` for `ticket`, read only                         |
| `ci-investigate`     | Find why a CI pipeline failed: code, flaky or infra; read only |
| `debug-investigate`  | Find a bug's root cause before any fix; read only              |


## Hooks

| Event           | Effect                                                                                                                                                                                 |
|-----------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `Stop`          | On a ticket branch with a plan, shows the step roadmap after each reply; silent otherwise                                                                                              |
| `Stop`          | On a ticket branch with a plan, adds time and tokens per step, tokens per model and the ticket's level to `metrics/summary.md` in the ticket folder; needs `php` with mbstring, silent |
| `turn.complete` | Desktop app only, where `Stop` messages are hidden: shows the same roadmap above the prompt                                                                                            |
| `tool.call`     | Desktop app only: before a question, refreshes the roadmap and shows it on the question card                                                                                           |


## Panes

Hooks module `hooks/index.tsx`, each feature is one file in `hooks/`.
In the desktop app, a button above the prompt opens each pane whose tool is available.

| Command      | Effect                                                                                                                    |
|--------------|---------------------------------------------------------------------------------------------------------------------------|
| `/worktrees` | Pane indexing the worktrunk worktrees and their local state; needs `wt`                                                   |
| `/fichiers`  | Pane of the changed files, against the base branch or uncommitted; a click opens the file in PhpStorm at its first change |
| `/tokens`    | Pane of the tokens spent per ticket, from each ticket's `metrics/state.json`; a click shows its steps and models          |


## Installation with claude code

```bash
claude plugin marketplace add git@github.com:Franck-dev-hub/agent-skills.git
claude plugin install franck-dev-skills@franck-dev-skills
```
