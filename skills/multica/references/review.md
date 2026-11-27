# Review format

In the user's language, in this order, nothing else.

## <key>: <title>

**In short**: files, lines added and removed, the verdict of each agent step, the estimated cost.

### To decide before validating

| # | Point | Agent's choice | Recommendation |
|---|---|---|---|

Only what the user must own: a choice the spec left open, a change wider than the spec, a behaviour the user sees, a doubt on production with the URL to check there.

### Good to know, no action

One line each: limits the agents stated, what was tested beyond the criteria.

### Commit <n> of <total>: `<subject>`

| File | Before | After | Problem solved | Trap avoided |
|---|---|---|---|---|

One table per commit of the series the agents proposed.

**To validate**: the diff is in the review folder, the screenshots are on the issue.
Ok: move the card to `validated`.
A change: a comment on the issue, and the card back to `ready`.

### Found on the way

One line each, with the URL to check: the out-of-scope findings of the agents, to turn into issues on the user's yes.
