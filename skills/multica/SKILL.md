---
name: multica
description: Use when the user runs /multica, to plan tracker tickets as Multica issues that Multica agents then code, check and document, to follow the Multica board (blocked issues, agent findings, reviews, cost), or to open the merge requests of validated issues. The user validates specs and reviews, and the skill never commits.
disable-model-invocation: true
argument-hint: <ticket-ids-or-urls> | (empty) | deliver
---

# Multica

Arguments: `$ARGUMENTS`.

| Argument | Mode |
|---|---|
| One or more ticket ids or URLs | [Plan](#plan) |
| Empty | [Follow](#follow) |
| `deliver` | [Deliver](#deliver) |

Multica runs coding agents on a kanban board: each column hands the issue to an agent or to the user.
This skill does what agents cannot do well alone: plan with the user, answer what blocks them, and deliver.

## Profile

Read `~/.claude/multica.local.md` first: its first profile whose `Remote:` pattern matches `origin` gives the values below (format: `references/local-profile.md`).
Without a matching profile, ask for the missing values once, in one message, and write the profile on the user's yes.
The tracker's statuses (Ready, In progress, In review, Done) come from the status map of the `ticket` skill's profile, `~/.claude/ticket.local.md`, row of this repo; missing: ask once and add the row there.

The profile names the Multica project, the status key of each role (`spec`, `spec to validate`, `ready`, `review`, `validated`, `done`, `human task`), the agents' spec format, the review folder and its work branch, the validation, usage and watch scripts, the plan folder, the tracker, the commit reference format, the merge request target and reviewer.

## Rules

- Never commit, push or open a merge request outside [Deliver](#deliver), and there only on the user's explicit yes.
  The validation script commits when the user moves a card to `validated`: that move is the user's approval.
  Never move a card to `validated` yourself, even on an ok in the chat.
- The tracker changes only by the status moves of [Tracker status](#tracker-status), each shown as the exact change and applied on the user's yes: never a comment, never a rewrite.
- No SSH, no access to a shared environment.
- Before moving a card, read its history (`multica issue timeline <key>`): the user may have moved it already.
  Moving a card that an agent is working on starts a second agent on it.
- One patch at a time in the review folder: the code of a new issue waits for the issue in progress (blockers).
- A blocker stops every agent on the issue, the Spec agent included: never block an issue that still needs its spec.

Commands: `references/cli.md`.

## Health

At the start of every mode, in one call, check and report only what fails:

- the project's runtime is online (`multica runtime list`).
- the validation timer is active (`systemctl --user is-active <timer>`).
- the agents' copy follows the work branch: the sync marker named in the profile holds the work branch's short head.
- the review folder is on the work branch.

A failure that blocks the mode stops it, with the command that fixes it for the user to run.

## Plan

1. Read each ticket from the tracker, read only, with the tool this session has for it (Redmine or Notion MCP, `glab`, `gh`), or from the text the user pasted.
2. Run `franck-dev-skills:dev-spec` on each ticket.
   Grill the user on every open point until none is left: an agent cannot ask back in real time.
3. Split the work into issues, one reviewable merge request each, and order them.
   A dependency is a real one only when an issue needs the code of another.
4. Show the plan and wait for the user's yes before writing anything:

   | # | Issue | Tracker | Level | Criteria | Waits for |
   |---|---|---|---|---|---|

   Below it, the tracker moves the plan starts: each ticket still Ready, or earlier, to In progress.
   The user's yes approves them too.

5. Create each issue (`references/cli.md`, Create).
   Its title opens on its milestone: a milestone of the plan keeps its own id (`M5 Sylius 1.14`), an issue added to a milestone takes its next number (`M0.21` after `M0.20`), never a letter.
   Its description holds:
   - the tracker reference on its first line, in the profile's format.
   - the request in two sentences.
   - no first name or person's name anywhere in it: a role instead (the client, the team).
   - the spec in the profile's spec format, its headings and markers word for word: the validation script and the Code agent find the spec and its open decisions by them.
     It opens on the key decisions (`K1`…), each readable alone, then the decisions (`D1`…), the open points turned into decisions.
   - one sentence per line, never a sentence cut over several lines, tables and code blocks unchanged.
6. Place them:
   - A spec made here: status `ready`, each issue blocked by the one before it, and the first blocked by every issue whose status lies between `ready` and `validated` in the project's workflow (`references/cli.md`, Workflow).
     The Spec agent is skipped: the user validated the spec here.
   - An issue whose spec needs an agent to reproduce something: status `backlog`, in plan order.
     The validation script sends every unblocked `backlog` issue to `spec` at once, and each stops in `spec to validate`.
   - A wait for a decision or a delivery is an issue too: status `backlog`, assigned to the user, blocking the issues that wait.
     The validation script moves it to `human task` once its own blockers are done, and the watch reports it.
     Moving it to `done` releases the issues that wait.
     Its description lists the steps, with their links, and what to bring back to this skill.
7. Add a Multica section to the ticket's `plan.md`, in the plan folder rule of `franck-dev-skills:ticket`: the issue keys, their order and their blockers.

## Follow

Write in the user's language.
Each issue gets its own section, opened by a `---` line and a heading `<key>: <title>`, so the user sees which issue each part is about.
Ask nothing about a spec or a review, in the chat or in the next-step box: the user answers by moving the card, and writes in the chat only to change something.

1. Show the board by column (`references/cli.md`, Board): key, title, column, blocked by.
2. **Blocked issues**, first.
   For each one:
   1. Read the agent's last comment, the spec, and the last run's messages when the comment does not say what failed (`references/cli.md`, Change).
      A refusal by the validation script is its `/note`.
   2. Find the cause and confirm it: read the code it names, reproduce it on the user's local stack when you can, check whether it also happens outside the agents' environment, read a line's origin before calling it wrong.
   3. A structuring decision goes to the user, with your recommendation: architecture, behaviour the user sees, data, production, security, a new dependency, or work added to the merge request.
   4. Settle everything else yourself and say so in one line: clarify a criterion, answer the agent, move what lies outside the issue to a new issue in `backlog`.
   5. Write a spec change as a decision in the description, with its base revision.
      Then post the answer as a plain comment: it wakes the assigned agent, which moves the card itself.
      Do not move the card as well: a ready status with the right agent already assigned starts nothing.
      When the answer is for the next agent, not the assigned one, write a `/note` and move the card yourself.
3. **Agent findings**: read the agent comments since the last follow.
   The time of the last follow per project is in `~/.local/state/multica-follow.json`, created on the first run and updated at the end of each follow.
   Sort each finding they report out of scope with [Findings](#findings), and apply the user's yes.
4. **Spec to validate**: check the spec against the profile's spec format and against the code it cites.
   Present its key decisions (`K1`, `K2`…), each with your recommendation, and check that no structuring choice hides in the other sections: architecture, behaviour the user sees, data, production.
   Every decision marked to validate must have its key decision: add the missing one before presenting.
   Check the dependencies against the board: a ticket whose code this one uses (class, route, column, configuration) needs its `Dépend de` line and K, and a declared one must really be used.
   Settle the rest yourself and say so in one line.
   Once the card is in `ready`, the validation script renames the open marks to validated.
   The user validates by moving the card to `ready`; an answer in the chat becomes a decision in the description, and the card moves only on the user's request.
5. **Review**: present the issue in the review folder in the format of `references/review.md`.
   Before calling a removed line a fix, read its origin (`git blame` on the work branch, then the commit and its ticket): a line that looks wrong may be a client request.
   Its findings go through [Findings](#findings): one tied to the issue sends it back to Code instead of a validation.
6. **Human tasks**: list the `human task` issues with no open blocker.
   They are due now: say what each one releases.
7. **Tracker status**: propose the moves of [Tracker status](#tracker-status) that the board now calls for.
8. **Cost**: run the usage script and flag an issue above the profile's threshold, or with more than two code runs.
9. **Watch**: run the profile's watch script in the background (`run_in_background`), unless this session already runs one.
   After a full follow, add `--from-now`: what this pass covered is not reported again.
   It exits when an issue starts waiting for the user (blocked, spec to validate, review, human task) and prints those issues: that wakes this session.
   Then run the steps above for those issues only, and run the watch again without `--from-now`: it compares with its last wake, so an issue that arrived in between wakes the session at once.
   It is the only alert: a board followed from no open session warns no one.

## Deliver

1. List the issues done and not yet delivered, with the branch and commit each one got (the validation script's note on the issue).
   Delivered keys are kept per project in `~/.local/state/multica-follow.json`, updated once the merge requests are open.
2. Ask: one merge request per issue or one for all, and the target branch (default from the profile).
3. Write each description in the user's merge request format, in a scratch file.
4. Show the command that pushes and opens the merge request in one go, with the reviewer from the profile, and run it only on the user's yes.
5. With the command, show the tracker moves the delivery starts: each ticket whose issues are all in it, to In review.

## Findings

A bug or gap an agent reports outside its criteria goes one of two ways, proposed to the user with everything already written:

| The finding | Proposal | On the user's yes |
|---|---|---|
| Tied to the issue: same path or same code as its criteria, and its fix changes neither the issue's level nor the screens it touches | A decision and a criterion to add to the spec, worded in full | Write them in the description, with its base revision, then a `/note` and the card back to `ready`: Code fixes it and every check runs again |
| Unrelated, or tied but it would raise the level or reach another screen | The new issue's description in full: tracker reference, aim, finding, reproduction, expected proofs, out of scope | Create it in `backlog`, titled by the milestone rule of [Plan](#plan), where the validation script sends it to Spec |

A finding the user leaves aside is listed once and not proposed again.

## Tracker status

An issue names its tracker ticket on its first line, and one ticket may have several issues.
A ticket moves forward only, to the status its least advanced issue calls for:

| Its issues | Ticket status |
|---|---|
| At least one past `backlog` | In progress |
| All delivered: merge request open | In review |
| All merge requests merged (`glab mr view`, `gh pr view`) | Done |

Show each move as `<ticket>: <current> → <new>`, then apply the approved ones with the tracker commands of the `ticket` skill (`references/trackers.md`, `gitlab.md`, `github.md`).
A ticket already at or past its status is left alone.
