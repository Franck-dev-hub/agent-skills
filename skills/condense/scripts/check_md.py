#!/usr/bin/env python3
"""Compare a Markdown file before and after condensing.

Usage: check_md.py [--essential] <before.md> <after.md>

Lossless: exit 1 when a hard invariant is lost: frontmatter, headings, URLs,
link targets, numbers or the number of fenced blocks.
Removed inline code, HTML comments and changed fence lines are printed for
review only.

Essential: exit 1 when the frontmatter changed, a URL or a number was added,
or a relative link or anchor of <after.md> leads nowhere.
Added inline code is printed for review only.
"""

import difflib
import os
import re
import sys

FENCE = re.compile(r"^ {0,3}(`{3,}|~{3,})")
HEADING = re.compile(r"^ {0,3}#{1,6}\s+(.*?)\s*#*\s*$")
LIST_MARKER = re.compile(r"^\s*\d+[.)]\s")
URL = re.compile(r"https?://[^\s)>\]\"'`]+")
LINK_TARGET = re.compile(r"\]\(([^)\s]+)")
WIKI_LINK = re.compile(r"\[\[([^\]]+)\]\]")
INLINE_CODE = re.compile(r"`([^`\n]+)`")
NUMBER = re.compile(r"(?<![\w.])\d+(?:[.,:]\d+)*(?![\w])")
HTML_COMMENT = re.compile(r"<!--.*?-->", re.S)


def split(text):
    """Return frontmatter, prose lines and fenced blocks."""
    frontmatter = ""
    if text.startswith("---\n"):
        end = text.find("\n---", 4)
        if end != -1:
            frontmatter = text[: end + 4]
            text = text[end + 4 :]

    prose, fences, current, marker = [], [], None, None
    for line in text.splitlines():
        match = FENCE.match(line)
        if current is None and match:
            marker, current = match.group(1), [line]
        elif current is not None:
            current.append(line)
            if line.strip().startswith(marker[0] * len(marker)) and line.strip().strip(marker[0]) == "":
                fences.append(current)
                current = None
        else:
            prose.append(line)
    if current is not None:
        fences.append(current)
    return frontmatter, prose, fences


def invariants(prose):
    joined = "\n".join(prose)
    # Inline code is matched first so its content does not count as prose numbers.
    without_code = INLINE_CODE.sub(" ", joined)
    without_markers = "\n".join(LIST_MARKER.sub("", line) for line in without_code.splitlines())
    return {
        "headings": {m.group(1) for line in prose if (m := HEADING.match(line))},
        "URLs": set(URL.findall(joined)),
        "link targets": set(LINK_TARGET.findall(joined)) | set(WIKI_LINK.findall(joined)),
        "numbers": set(NUMBER.findall(URL.sub(" ", without_markers))),
    }


def slugs(path):
    """Anchors of a Markdown file, as GitHub and GitLab build them."""
    with open(path, encoding="utf-8") as f:
        _, prose, _ = split(f.read())
    found = {}
    for line in prose:
        match = HEADING.match(line)
        if match:
            slug = re.sub(r"[^\w\- ]", "", match.group(1).lower()).replace(" ", "-")
            count = found.get(slug, 0)
            found[slug] = count + 1
            yield f"{slug}-{count}" if count else slug


def dead_links(prose, path):
    for target in LINK_TARGET.findall("\n".join(prose)):
        if re.match(r"[a-z]+:", target):
            continue
        name, _, anchor = target.partition("#")
        file = os.path.join(os.path.dirname(os.path.abspath(path)), name) if name else path
        if not os.path.exists(file):
            yield target
        elif anchor and file.endswith((".md", ".markdown")) and anchor not in slugs(file):
            yield target


def essential(before, after, after_path):
    fm_before, prose_before, fences_before = split(before)
    fm_after, prose_after, _ = split(after)
    failed = False

    if fm_before != fm_after:
        print("FAIL frontmatter changed")
        failed = True

    # A fenced block of the original may have become prose: its facts are not new.
    known = invariants(prose_before + [line for fence in fences_before for line in fence])
    code = " ".join(INLINE_CODE.findall("\n".join(prose_before)))
    known["numbers"] |= set(NUMBER.findall(code))
    now = invariants(prose_after)
    for name in ("URLs", "numbers"):
        added = sorted(now[name] - known[name])
        if added:
            print(f"FAIL {name} added: {added}")
            failed = True

    dead = sorted(set(dead_links(prose_after, after_path)))
    if dead:
        print(f"FAIL links that lead nowhere: {dead}")
        failed = True

    for added in sorted(set(INLINE_CODE.findall("\n".join(prose_after))) - set(INLINE_CODE.findall(before))):
        print(f"REVIEW inline code added: `{added}`")
    return failed


def main(before_path, after_path, only_essential=False):
    with open(before_path, encoding="utf-8") as f:
        before = f.read()
    with open(after_path, encoding="utf-8") as f:
        after = f.read()

    if only_essential:
        failed = essential(before, after, after_path)
        print(f"lines {before.count(chr(10))} -> {after.count(chr(10))}, chars {len(before)} -> {len(after)}")
        return 1 if failed else 0

    fm_before, prose_before, fences_before = split(before)
    fm_after, prose_after, fences_after = split(after)
    failed = False

    if fm_before != fm_after:
        print("FAIL frontmatter changed")
        failed = True

    inv_before, inv_after = invariants(prose_before), invariants(prose_after)
    for name, values in inv_before.items():
        missing = sorted(values - inv_after[name])
        if missing:
            print(f"FAIL {name} missing: {missing}")
            failed = True

    if len(fences_before) != len(fences_after):
        print(f"FAIL fenced blocks: {len(fences_before)} before, {len(fences_after)} after")
        failed = True
    else:
        for index, (old, new) in enumerate(zip(fences_before, fences_after), 1):
            if old != new:
                print(f"REVIEW fence {index} ({old[0].strip()}), every changed line must be a comment:")
                for line in difflib.unified_diff(old, new, lineterm="", n=0):
                    if not line.startswith(("---", "+++", "@@")):
                        print(f"  {line}")

    for code in sorted(set(INLINE_CODE.findall("\n".join(prose_before))) - set(INLINE_CODE.findall("\n".join(prose_after)))):
        print(f"REVIEW inline code removed: `{code}`")

    removed = sorted(set(HTML_COMMENT.findall("\n".join(prose_before))) - set(HTML_COMMENT.findall("\n".join(prose_after))))
    for comment in removed:
        print(f"REVIEW HTML comment removed: {comment}")

    print(f"lines {before.count(chr(10))} -> {after.count(chr(10))}, chars {len(before)} -> {len(after)}")
    return 1 if failed else 0


if __name__ == "__main__":
    arguments = [a for a in sys.argv[1:] if a != "--essential"]
    if len(arguments) != 2:
        sys.exit(__doc__)
    sys.exit(main(*arguments, only_essential=len(arguments) < len(sys.argv) - 1))
