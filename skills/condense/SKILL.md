---
name: condense
description: "Use when asked to shorten, condense, compress, tighten or cut files or folders to the essentials, for agents and humans to read (\"raccourcis ce fichier\", \"compresse ce md\", \"condense\", \"allège\", \"coupe à l'essentiel\", \"nettoie les commentaires\"). A Markdown doc keeps only what its reader needs, or loses no fact when asked for lossless; any other file has only its comments cleaned. Not for writing or reviewing Obsidian notes, use obsidian-note."
---

# Condense

Arguments: one or more file or folder paths.
A folder is walked recursively.
Goal: the shortest text its reader can act on.
Readers: agents act on the text, humans must understand it at first read.

## Mode

| File                                                                                                                        | Mode                                                |
|-----------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------|
| `.md`, `.markdown`                                                                                                          | `essential`                                         |
| Records and instructions: ADR, changelog, licence, credits, `SKILL.md`, `AGENTS.md`, `CLAUDE.md`, plan of work not finished | `lossless`                                          |
| Any Markdown when the user or the calling skill says `lossless` ("sans perte", "without losing information")                | `lossless`                                          |
| Code, config, templates                                                                                                     | Comments only; code and strings stay byte-identical |
| No comment syntax (`.json`, `.txt`)                                                                                         | Skipped, said in the report                         |

- `essential`: content is cut, not only words. When unsure, cut and report it.
- `lossless`: losing a fact is worse than keeping a redundant one. When unsure, keep.

A file the user names for `essential` is essential, except a licence or credits text.

## 1. Before editing

Expand folders into files:

- In a git repo: `git ls-files -co --exclude-standard <dir>`, so ignored files stay out.
- Outside git: `find <dir> -type f`, without `.git`, `vendor`, `node_modules`, `var`, `dist`, `build`.
- Drop binaries, lock files, minified and generated files.
- Show the file count per mode. Over 30 files, ask before going on.

For each file:

1. Copy the original, keeping its path so two `README.md` do not collide:
   `mkdir -p "<tmp-dir>/$(dirname <file>)" && cp <file> "<tmp-dir>/<file>"` (`<tmp-dir>` from `mktemp -d`).
2. `lossless`: list every information unit: rule, fact, number, version, path, command, name, URL, warning, condition, exception, and any example that is the only one covering its case.
3. `essential`: name the reader and what they come to do, in one line. The keep test below is answered for that reader.

## 2. What never changes

- Frontmatter: a SKILL.md `description` is a trigger, Obsidian properties are data.
- A heading another file or section links to (`#anchor`, `[[File#Section]]`): grep the repo for it first. `lossless` keeps every heading.
- `lossless`: code lines in fenced blocks, tables' data, URLs.
- `essential`: what stays is never reworded into a new fact. A block is kept as it is or cut whole.
- Machine-read comments: shebang, encoding line, licence header, typed tags (`@var`, `@param`, `@return`, `@throws`, `@phpstan-*`, `@psalm-*`), annotations and attributes, `phpstan-ignore`, `phpcs:`, `eslint-`, `@ts-`, `noqa`, `type: ignore`, `prettier-ignore`, `#region`, `go:build`, `shellcheck`, TOC or markdownlint markers.
- `TODO` and `FIXME` with a ticket: shorten the text, keep the reference.
- Commented-out code: not deleted, listed in the report.
- A comment that contradicts the code: not changed, listed in the report; either side may be wrong.

## 3. Code references

Applies to prose and comments.

Keep a code reference when the reader acts on it or cannot find the thing without it:

- a path to edit, a command to run, a config key, an env var;
- the API the text documents;
- a symbol with no plain-language name.

Otherwise describe the behaviour: "the cart total is recomputed" over `CartCalculator::recompute()`.
Drop `path:line`: it rots with the next edit.
A comment does not name the code next to it.

## 4. Markdown, essential

Keep a line only when both hold:

1. The reader acts on it, or would break something or choose wrong without it.
2. They cannot get it faster from the code, the data, a command's help or another doc of the repo.

Cut, and do not only shorten:

| Cut                                                                              | Leave instead                            |
|----------------------------------------------------------------------------------|------------------------------------------|
| Inventory of what the code or data already lists                                 | The folder that holds it, once           |
| Example of a shape that real files show                                          | "Read one of its files"                  |
| How the code works                                                               | The rule or the trap a change can break  |
| Finished work, history, roadmap items done                                       | Nothing                                  |
| Same fact twice, in the file or across the given files                           | The copy where a reader looks, or a link |
| Obsolete text: a file, command or route `git ls-files` or a grep no longer finds | Nothing                                  |
| Justification of an obvious choice                                               | Nothing                                  |
| A section left with one line                                                     | The line in its neighbour                |

Always keep: a trap, a decision that is not obvious and its why, an order that matters, a limit set from outside, the commands to start, test and ship.

A file that keeps more than half its lines gets a second pass: ask of each section what breaks if it goes.
Then apply section 5 to what is left.

## 5. Markdown prose, both modes

Cut:

- Intros, outros, restatements, meta-commentary ("this section explains").
- Filler and hedges that carry no information.
- Duplicates inside the file: keep the most specific copy, where a reader would look for it.

Rewrite:

- Active voice, direct sentences, the verb first in instructions.
- A paragraph listing items becomes a list or a table.
- Keep the file's language.
- One term per thing: no synonym for a name the text already uses.
- A pronoun only when what it stands for is obvious; otherwise repeat the noun.
- No invented abbreviation (`cfg`, `impl`): it costs the same tokens and reads slower.
  Standard acronyms (API, DB) stay.
- No arrow in place of a verb in prose.
- A compressed form that is not shorter than the plain sentence stays plain.

Rewrites keep the exact meaning of:

| Trap      | Example                                             |
|-----------|-----------------------------------------------------|
| Modality  | `must`, `should`, `may` are three different rules   |
| Negation  | `never`, `not`, `only`                              |
| Condition | `unless`, `only when`, `except`, `if`               |
| Scope     | `all`, `each`, `some`, `at least`                   |
| Merge     | Two rules joined into one must keep both conditions |

## 6. Comments

Applies to code files and to fenced blocks in Markdown.
The comment rule of the project's `AGENTS.md` or `CLAUDE.md` wins over this section.

- Delete a comment that restates the code below it.
- Delete edit narration ("changed to a set", "now uses X"); a warning still true inside it is rewritten in the present tense.
- Keep a comment that gives a why: constraint, trade-off, trap, link to an issue.
  Rewrite it to one line when it fits.
- A tag-less one-line docblock in PHP or JS becomes `//`; keep `/** */` when it carries a tag.
- Several files: the same why in two files stays where someone would make the mistake.

## 7. Proposed cuts, lossless only

Content that no longer earns its place, listed in the report and never applied:

- Duplicate across files: name the file that keeps it and the copy to replace with a link.
- Obsolete text: names a file, function, route or command that no longer exists (check with
  `git ls-files` or a grep), recipes and inventories of finished work, a temporary note whose condition is met.
- An oversized file whose job is done, such as a project skill or plan kept after its work landed.

Each item gives `path:line`, the reason and the proposed cut.

## 8. Verify

Markdown, from the directory the paths are relative to:

```bash
php <skill-dir>/scripts/check_md.php <tmp-dir>/<file> <file>               # lossless
php <skill-dir>/scripts/check_md.php --essential <tmp-dir>/<file> <file>   # essential
```

- `FAIL` in `lossless`: restore the lost item, rerun until it passes.
- `FAIL` in `essential`: a fact was invented, or a link or anchor leads nowhere. Fix it, rerun until it passes.
- `REVIEW`: confirm each removed fence line is a comment, each HTML comment and inline code was meant to go.

Code files:

- Every hunk of `diff -u <tmp-dir>/<file> <file>` touches comments only.
- Run the syntax check when the language has one: `php -l`, `node --check`, `python3 -m py_compile`, `bash -n`.

`lossless`: then check each information unit from step 1 against the new file.
`essential`: then check that every command and path left in the file exists, and grep the repo for links to a heading that went.

## 9. Report

```
| File | Mode | Lines      | Chars      | Check             |
|------|------|------------|------------|-------------------|
| <f>  | <m>  | <n> -> <n> | <n> -> <n> | ok or format only |

### Cut sections (essential)
- <file>, "<heading or subject>": <reason>

### Removed content (lossless)
- <file>:<line before> "<sentence or comment>": <reason>

### Replaced references
- <file>:<line before> `<code>` -> "<plain words>"

### Kept for review
- <file>:<line> commented-out code
- <file>:<line> contradicts the code: <what differs>

### Proposed cuts, not applied (lossless)
- <file>:<line> duplicate of <other>:<line>: keep it in <file>, link from here
- <file>:<line> obsolete: <reason>, cut <what>
```

Cut sections are one line per section or subject, never per sentence. Give the `<tmp-dir>` that holds the originals.
Removed content lists every cut that dropped meaning, not wording.
Empty list: say "no content removed, wording only".
`format only`: the file's only change is layout (one sentence per line, list or table split), so it
grows or barely shrinks; the user judges whether that diff is worth keeping.
