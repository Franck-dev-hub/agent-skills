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

One table per commit of the series the agents proposed, every commit in this one review.

**To validate**: the diff is in the review folder, the screenshots are on the issue.
Ok for the whole series: the user moves the card to `validated` themselves, which makes every commit above.
A change: a comment on the issue, and the card back to `ready`.

End the review there: no question in the chat, since the card move is the answer.

### Found on the way

Each finding of the agents, with the URL to check, sorted by the skill's Findings rule: tied to the issue, the decision and criterion to add; unrelated, the new issue's description in full.
One tied to the issue replaces the validation: the user's yes sends the issue back to Code.
