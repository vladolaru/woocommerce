# How the results are merged

The tool keeps no state file. What is in core, and where it came from, is only in the commits and their trailers, the `WooPayments-...` lines in a message. A merge that drops commits or trailers drops that record.

## The import: a merge commit, twice

The import is a line of commits that is not connected to core. Two merges bring it in:

1. **On the pull request's branch**, one `git merge --no-ff --allow-unrelated-histories` brings the import in. `import` prints the command. Nothing else belongs in that commit: `verify` on it shows every line that comes neither from core nor from the tool.
2. **The pull request itself** is merged with "Create a merge commit". Core has to allow that for this one pull request.

| Done differently | What breaks |
| --- | --- |
| Squashed | The history is gone: `git blame` shows one commit and one author for all of it. `verify` has nothing to check. |
| Rebased | Every commit gets a new id, and core's branch would hold thousands of commits in which core's own files do not exist. |
| A repair inside the merge commit | `verify` reports it. Put repairs in a commit after the merge, where people can see them. |

Core's trunk can move while the pull request is open. Merge trunk into the branch as usual; do not make the import again for that.

## A port: squashed, with its trailers

A port is one commit, so core's usual squash fits. **The trailers must stay in the squashed message, each on a line of its own.** GitHub fills in the message of a pull request's only commit, trailers included. With a second commit on the branch, or with a message that someone edits by hand, check that they are still there.

| Done differently | What breaks |
| --- | --- |
| The trailers are lost | `list` shows the pull request as not ported, and `port` does not refuse to port it again. `verify` cannot check the commit. |
| Two ports squashed into one commit | `list` finds both, but `verify` refuses a commit with two sources. |
| Merged with a merge commit | Nothing breaks. `verify` then takes the port's own commit, not the merge. |

After the merge, `verify <commit on trunk>` checks the squashed commit in the same way as before.

**To take a port back,** revert it as usual. The port's own commit stays in the history, so `list` still counts it as ported; say in the message of the revert why it went and what should happen to it. **To bring it back, revert the revert.** A second `port --force` also works, but then `list` reports the change as ported twice from then on.

If the trailers of a merged port are lost, do not rewrite trunk. Make an empty commit whose message has the `WooPayments-Commit` line (`git commit --allow-empty`), and `list` counts the port again.
