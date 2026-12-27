# How the results are merged

> WooCommerce core squashes pull requests as a rule. **One pull request must have a merge commit instead: the import.** Squashing it loses the extension's history and every record of what was ported. Everything after it is an ordinary pull request.

The tool keeps no state file. What is in core, and where it came from, is only in the commits and their trailers, the `WooPayments-...` lines in a message. A merge that drops commits or trailers drops that record.

## The route

Every pull request goes into trunk.

| Step | Pull request | Merged with |
| ---: | --- | --- |
| 1 | This tool | a squash |
| 2 | [The repair of core's changelog check](#the-changelog-check), which otherwise fails on step 3 | a squash |
| 3 | [The import](#the-import), with the settings that keep core's checks working | **a merge commit**, by an administrator |
| 4 | Ports, the start of the built-in, changes to the carried code or to the tool, and all other work | a squash |

**When to do step 3:** soon after a release has branched off, so that trunk is already at the next version and the code has the longest time there before a release. The extension must have merged everything that `doctor` asks for.

## The import

The import is a line of commits that is not connected to core. Two merges bring it into trunk:

1. **On the pull request's own branch**, one `git merge --no-ff --allow-unrelated-histories` brings the import in. `import` prints the command. Nothing else belongs in that commit: `verify` on it shows every line that comes neither from core nor from the tool. What the pull request [needs besides](../README.md#what-the-import-pull-request-needs-besides-the-tools-output) goes into commits after it, in the same pull request.
2. **The pull request itself** is merged into trunk with [a merge commit that a person pushes](#how-to-make-the-merge-commit).

Only the first merge can be checked. `verify` on the second one names the first and prints the command that checks it.

| Done differently | What breaks |
| --- | --- |
| Squashed | The history is gone: `git blame` shows one commit and one author for all of the code, `list` says that nothing was ported, and `verify` has nothing to check. |
| Rebased | Every commit gets a new id, and trunk would hold thousands of commits in which core's own files do not exist. |
| A repair inside the merge commit | `verify` reports it. Put repairs in a commit after the merge, where people can see them. |

**When the tool changes after the import,** `verify` on the import's merge can say that the tool now makes another import, and names the files. That is no fault of the import. The message says how to check it with the tool as it was.

### When trunk moves while the pull request is open

Merge trunk into the pull request's branch. Do not make the import again for that.

1. Run `git fetch origin` and then `git merge origin/trunk` on that branch. Without the first command, you merge an old trunk.
2. **Resolve each conflict by keeping both sides.** They are in settings files, where the pull request has added lines beside lines that trunk changed. **`pnpm-lock.yaml` is the exception.** Never put it together by hand: resolve the other files first, then run `pnpm install`, which writes it again.
3. **Look at `plugins/woocommerce/phpunit.xml` also when git reports nothing.** When trunk adds a test suite that covers the folder of the carried tests, that suite needs the line that leaves them out too: `<exclude>./tests/php/src/Internal/WooPayments</exclude>`. Git does not show this. Without the line, the jobs of that suite die in CI.

**While the pull request has a conflict with trunk, GitHub starts no CI on it.** In a simulation with older states of trunk, two weeks of trunk's commits brought no conflict, and four weeks brought two, in `phpunit.xml` and `.markdownlintignore`.

### What GitHub does not show

**GitHub cannot show this pull request whole.** The one in a rehearsal had 7,216 commits and 2,953 files:

| On GitHub | What a reviewer can do |
| --- | --- |
| Lists the newest 250 commits | Run `git log --first-parent --oneline origin/trunk..<its branch>`. It shows the merge of the import and what came after it. |
| Shows no diff of the whole, and no content for some files | Read what people wrote: `git log --first-parent --no-merges -p <the merge of the import>..<its branch>`. Read what changes in files that trunk has already: `git diff --diff-filter=a origin/trunk...<its branch>`. In the rehearsal those were 10 files. |
| Lists at most 3,000 files | Count them: `git diff --name-only origin/trunk...<its branch> \| wc -l`. Core's CI chooses its jobs from GitHub's list, so above that number it can miss some. Run those by hand then. |

### The changelog check

**It fails on the import,** because it asks GitHub for the diff, and GitHub refuses one of more than 300 files. With it fails core's one required check, "Evaluate Project Job Statuses". Ticking "does not require a changelog entry" does not help: the check also runs when a pull request brings entries.

**An ordinary pull request can repair it, without an administrator.** The script, `tools/monorepo/check-changelogger-use.php`, can already compare two git refs instead of asking GitHub. The job in `ci.yml` must call it that way, and fetch the history that this needs. Do this before the import. Until it is done, run the check by hand on the pull request's branch.

It has three parts. The first finds missing entries, the second wrong ones. The third names each entry with a message of more than one line, and prints nothing when all is well:

```sh
php tools/monorepo/check-changelogger-use.php --debug origin/trunk HEAD
pnpm --filter='@woocommerce/plugin-woocommerce' changelog validate
git ls-files -- '*/changelog/*' ':!:*/changelog/*.md' ':!:*/changelog/*.txt' ':!:*/changelog/.*' |
    xargs awk 'FNR == 1 { head = 1; lines = 0; entry = 0 }
        head && /^Significance:/ { entry = 1 }
        head && /^[[:space:]]*$/ { head = 0; next }
        ! head && NF && entry && ++lines == 2 { print FILENAME }'
```

When the first part names another package than `@woocommerce/plugin-woocommerce`, run the second for that one too.

### How to make the merge commit

GitHub's button cannot make one: core's repository allows only squash merges, for every branch. **An administrator makes it possible, and one person makes the merge on their machine and pushes it.**

**What an administrator is needed for.** Trunk takes changes only through a pull request, and its merge queue squashes. So nobody with ordinary rights can bring a merge commit there. This is needed once.

**A proposal for what to ask for; nobody has tried it:** a short bypass of trunk's two rulesets, `merge-queue-trunk` and `trunk-approval`, for that one person. The repository's settings and the queue then stay as they are.

**A bypass also goes past the required check and the code owner's review, and nothing enforces them before a push.** So look at the pull request first: its checks are green, and it is reviewed. Then:

```sh
git fetch origin
git switch trunk
git merge --ff-only origin/trunk
git merge --no-ff -m "Merge pull request #<number>: <title>" origin/<the pull request's branch>
git push origin HEAD:refs/heads/trunk
```

When trunk has moved in the meantime, git refuses the push. Go back with `git reset --hard origin/trunk`, and start again. Take the bypass away right after the push.

In a rehearsal, GitHub showed the pull request as merged within seconds. It recorded the pushed commit as the merge, and the person who pushed as the one who merged. This is different from the button:

- The message is what you type. Without the pull request's number in it, the history does not name the pull request.
- You are the committer, and the signature is yours and not GitHub's.

**One limit:** the rehearsal ran in a fork that has merge commits switched on. That a push does not depend on that setting follows from what the setting is for, the merging of pull requests on GitHub. Nobody has seen it in core's repository.

### After the merge

Trunk's own line of history has one new commit. `list`, `git blame` and `verify` on a port work on trunk from then on. Run `list` there: it names what the extension has merged since the import tip, and that is what to port first.

## A port

Make its branch from trunk, and open the pull request against trunk. `list` reads the history of what is checked out, so run it on trunk, or on a branch made from it.

A port is one commit, so core's usual squash fits. **The trailers must stay in the squashed message, each on a line of its own.** GitHub fills in the message of a pull request's only commit, trailers included. GitHub also adds the co-authors below them, and the squashed commit belongs to whoever opened the pull request; the extension's author becomes a co-author. With a second commit on the port's branch, or with a message that someone edits by hand, check that they are still there. The text of the pull request ends with a copy of these lines, under "Ported from". A port that changes no file is merged in the same way; the README says [what nobody has tried yet](../README.md#port-a-pull-request).

| Done differently | What breaks |
| --- | --- |
| The trailers are lost | `list` shows the pull request as not ported, and `port` does not refuse to port it again. `verify` cannot check the commit. |
| Two ports squashed into one commit | `list` finds both, but `verify` refuses a commit with two sources. |
| Merged with a merge commit | Nothing breaks. `verify` then takes the port's own commit, not the merge. |
| An empty port is closed, not merged | Nothing in core says that the pull request is dealt with. `list` shows it as not ported, and the next person ports it again. |

After the merge, `verify <squashed commit>` checks it in the same way as before. Files that other commits of the pull request changed are then on its list.

**To take a port back,** revert it as usual. The port's own commit stays in the history, so `list` still counts it as ported; say in the message of the revert why it went and what should happen to it. **To bring it back, revert the revert.** A second `port --force` also works, but then `verify` and `list` report that the change is in core twice.

If the trailers of a merged port are lost, do not rewrite trunk's history. Make an empty commit whose message has the `WooPayments-Commit` line (`git commit --allow-empty`), and `list` counts the port again.
