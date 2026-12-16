# Repository Agent Instructions

## Git ownership

- The user creates commits manually.
- Do not run `git commit`, `git push`, `git tag`, or amend/rebase commits unless the user explicitly requests that Git operation.
- A commit-message request authorizes staging the changes for that commit.

## Commit-message assistance

When the user asks for a commit message:

1. Review Git status and diffs to identify the changes that belong in the commit.
2. Stage the relevant files or hunks using explicit paths. Preserve existing staged changes and leave unrelated edits unstaged. If unrelated changes are already staged, flag them for the user.
3. Verify the staged diff and use it as the basis for the message.
4. Return one complete, copy-ready commit message in a fenced text block.
5. Use Conventional Commit style with an imperative subject, normally no longer than 72 characters.
6. Add a concise body when the changes cover multiple files or need context.
7. Leave one blank line before co-author trailers.
8. Preserve relevant existing trailers and never add the same trailer twice.
9. Leave commit creation to the user.

Append the trailer belonging to the assistant that prepared the commit message:

- Codex: `Co-authored-by: Codex <codex@openai.com>`
- Claude: `Co-authored-by: Claude <noreply@anthropic.com>`

If both assistants materially contributed to the changes covered by the commit, include both trailers, each on its own line. Do not attribute an assistant that did not contribute.
