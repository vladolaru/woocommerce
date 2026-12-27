# How the results are merged

> WooCommerce core squashes pull requests as a rule. **Three kinds of pull request must have a merge commit instead: the import, each merge of trunk into the long-lived branch, and that branch into trunk.** Squashing the import or the branch loses the history and every record of what was ported. Squashing a merge of trunk brings its conflicts back at the next one.

The tool keeps no state file. What is in core, and where it came from, is only in the commits and their trailers, the `WooPayments-...` lines in a message. A merge that drops commits or trailers drops that record.

## The route

The import does not go straight into trunk. A long-lived branch of core takes it, and all work on the built-in happens there until the branch goes into trunk, once, before the feature freeze of a release. Below, "the branch" is this one.

| Step | Pull request | Goes into | Merged with |
| ---: | --- | --- | --- |
| 1 | This tool. Write the branch's name under `pull_request_branches_in_core` in `config/extension.json` here, so that `port` refuses to commit on it. | the branch | a squash |
| 2 | [The import](#the-import) | the branch | **a merge commit** |
| 3 | Ports, changes to the tool, and all other work | the branch | a squash |
| 4 | [Trunk's new commits](#trunk-into-the-branch), every two weeks | the branch | **a merge commit** |
| 5 | [The branch](#the-branch-into-trunk) | trunk | **a merge commit** |
| 6 | Ports and changes to the tool after that | trunk | a squash |

**The branch needs protection settings of its own:** they allow merge commits, and they have no merge queue, because core's queue squashes. For step 5, an administrator must allow a merge commit into trunk for that moment and take the pull request past the queue.

**A squash by mistake** was tried on a copy of such a branch, for step 5: `list` then says that nothing was ported, and `git blame` shows one author for all of the code.

**To bring the import straight into trunk,** follow the same steps with trunk in the branch's place. Steps 4 and 5 then fall away, step 2 is the one that needs the administrator, and what [the branch into trunk](#the-branch-into-trunk) says about GitHub's limits and the last review list counts for the import.

## The import

The import is a line of commits that is not connected to core. Two merges bring it into the branch:

1. **On the pull request's own branch**, one `git merge --no-ff --allow-unrelated-histories` brings the import in. `import` prints the command. Nothing else belongs in that commit: `verify` on it shows every line that comes neither from core nor from the tool. What the pull request [needs besides](../README.md#what-the-import-pull-request-needs-besides-the-tools-output) goes into commits after it.
2. **The pull request itself** is merged with "Create a merge commit".

Only the first merge can be checked. `verify` on a merge around it, GitHub's or the one into trunk, names the first merge and prints the command that checks it.

| Done differently | What breaks |
| --- | --- |
| Squashed | The history is gone: `git blame` shows one commit and one author for all of it. `verify` has nothing to check. |
| Rebased | Every commit gets a new id, and the branch would hold thousands of commits in which core's own files do not exist. |
| A repair inside the merge commit | `verify` reports it. Put repairs in a commit after the merge, where people can see them. |

The branch can move while the pull request is open. Merge the branch into the pull request as usual; do not make the import again for that.

**When the tool changes after the import,** `verify` on the import's merge can say that the tool now makes another import, and names the files. That is no fault of the import. The message says how to check it with the tool as it was.

## Trunk into the branch

1. Make a branch from the long-lived one, and run `git merge origin/trunk` there.
2. **Resolve each conflict by keeping both sides.** They are in settings files, where the branch has added lines beside lines that trunk changed.
3. **Look at `plugins/woocommerce/phpunit.xml` also when git reports nothing.** When trunk adds a test suite that covers the folder of the carried tests, that suite needs the line that leaves them out too: `<exclude>./tests/php/src/Internal/WooPayments</exclude>`. Git does not show this. Without the line, the jobs of that suite die in CI.
4. Open the pull request into the branch, and merge it with "Create a merge commit".

A merge every two weeks costs the least. This is what collided in a rehearsal, by the age of the last merge:

| Trunk's new commits | Files that collide |
| --- | --- |
| about 2 weeks | none |
| about 4 weeks | `phpunit.xml`, `.markdownlintignore` |
| about 8 weeks | also `phpcs.xml` |
| about 12 weeks | also `eslint.config.mjs` and `AGENTS.md` |

**Done as a squash,** git does not know that trunk's commits are in the branch. The next merge starts from the old common commit again, so conflicts that someone resolved come back, and the last pull request shows trunk's own changes as the branch's.

## The branch into trunk

Merge trunk into the branch one last time, so that this pull request has no conflict. [REVIEW.md](../REVIEW.md#the-branch-into-trunk) has the list for its reviewers.

**GitHub cannot show this pull request whole.** The one in a rehearsal had 7,216 commits and 2,953 files:

| On GitHub | What a reviewer can do |
| --- | --- |
| Lists the newest 250 commits | Run `git log --first-parent --oneline origin/trunk..<the branch>`. It has one line for each pull request into the branch, and each of them was reviewed. |
| Shows no diff of the whole, and no content for some files | Read what the branch changes in files that trunk has already: `git diff --diff-filter=a origin/trunk...<the branch>`. In the rehearsal those were 10 files. For any other path, add `-- <path>` to `git diff origin/trunk...<the branch>`. |
| Lists at most 3,000 files | Count them: `git diff --name-only origin/trunk...<the branch> \| wc -l`. Core's CI chooses its jobs from GitHub's list, so above that number it can miss some. Run those by hand then. |

**The changelog check fails there,** because it asks GitHub for the diff, and GitHub refuses one of more than 300 files. Ticking "does not require a changelog entry" does not help: the check also runs when a pull request brings entries, and the ports do. Run its two parts by hand instead, with the branch checked out:

```sh
php tools/monorepo/check-changelogger-use.php --debug origin/trunk HEAD
pnpm --filter='@woocommerce/plugin-woocommerce' changelog validate
```

After the merge, trunk's own line of history has one new commit. `list`, `git blame` and `verify` on a port work on trunk as they did on the branch. `port` then belongs on branches made from trunk.

## A port

**While the branch lives, a port goes into it:** make the port's branch from the long-lived one, and open the pull request against that. Trunk does not have the files yet. **After the branch is in trunk, a port goes into trunk.** `list` reads the history of what is checked out, so run it where the long-lived branch, or something made from it, is checked out. On trunk it knows of no port until the branch is there.

A port is one commit, so core's usual squash fits. **The trailers must stay in the squashed message, each on a line of its own.** GitHub fills in the message of a pull request's only commit, trailers included. GitHub also adds the co-authors below them, and the squashed commit belongs to whoever opened the pull request; the extension's author becomes a co-author. With a second commit on the port's branch, or with a message that someone edits by hand, check that they are still there. The text of the pull request ends with a copy of these lines, under "Ported from". A port that changes no file is merged in the same way; the README says [what nobody has tried yet](../README.md#port-a-pull-request).

| Done differently | What breaks |
| --- | --- |
| The trailers are lost | `list` shows the pull request as not ported, and `port` does not refuse to port it again. `verify` cannot check the commit. |
| Two ports squashed into one commit | `list` finds both, but `verify` refuses a commit with two sources. |
| Merged with a merge commit | Nothing breaks. `verify` then takes the port's own commit, not the merge. |
| An empty port is closed, not merged | Nothing in core says that the pull request is dealt with. `list` shows it as not ported, and the next person ports it again. |

After the merge, `verify <squashed commit>` checks it in the same way as before. Files that other commits of the pull request changed are then on its list.

**To take a port back,** revert it as usual. The port's own commit stays in the history, so `list` still counts it as ported; say in the message of the revert why it went and what should happen to it. **To bring it back, revert the revert.** A second `port --force` also works, but then `verify` and `list` report that the change is in core twice.

If the trailers of a merged port are lost, do not rewrite the history of the branch or of trunk. Make an empty commit whose message has the `WooPayments-Commit` line (`git commit --allow-empty`), and `list` counts the port again.
