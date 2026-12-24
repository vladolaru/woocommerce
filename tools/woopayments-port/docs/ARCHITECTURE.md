# Architecture

## The pipeline

```text
 extension commit                                           core commit
        |                                                        |
        v                                                        |
  ExtensionTree   which files come in, parsed                    |
        |                                                        |
        +--> RenameMap   old name -> new name   <-- NameTable    |
        +--> Placement   old path -> new path   <-- Layout       |
        |                                                        |
        v                                                        |
  Rewriter        for each file: rules -> edits -> new text      |
        |                                                        |
        v                                                        |
  TreeStore       one git tree for each extension commit         |
        |                                                        |
        |   import: ImportPlanner makes the line of commits      |
        |   port:   tree before, tree after                      |
        v                                                        v
  PortPlanner     applies the difference (three-way, as git cherry-pick)
        |
        v
  PortPlan        everything there is to know, nothing written yet
        |
        +--> PortReport   terminal, JSON, pull request text
        +--> Checkout     the only step that changes the core checkout
```

A dry run is this pipeline without the last arrow.

## Ideas to know

- **Edits, not printing.** The parser only finds positions. The rules answer with "replace these bytes by this text". Everything else stays as it was, byte for byte.
- **Rules do not see each other.** Each rule reads the original source. If two rules want to change the same text, the run stops. One overlap is allowed: a change inside text that another rule deletes is dropped.
- **Unknown code stops the run.** The rules know exact lists of cases. Everything else goes to `UnclearCode`, which stops with all places at once. There is no "probably".
- **The whole extension is the input.** A name or path in one file depends on other files, so a commit is always rewritten as a whole.
- **Removed code.** Files that core drops are still read, so the tool knows what they declare. `RemovedCode` finds every use of that in the files core keeps.
- **The workshop.** All work happens in a private git repository that borrows core's objects. It is a cache, except while a port waits for `port --continue`.
- **Trailers are the only record.** `WooPayments-Commit`, `WooPayments-Since`, `WooPayments-PR`, `WooPayments-Import` and `WooPayments-Tool` in core's commit messages say where a commit comes from. There is no state file in core. A trailer says where to look and proves nothing: `CommitVerifier` works out the range of the change by itself.
- **The tool checks itself.** A changed tool would make a wrong file and then find it right. So `SelfCheck` compares the tool's own files with the current commit before anything is made or verified.
- **The fingerprint.** `WooPayments-Tool` holds the version and a hash of the code, templates, configuration, data and `composer.lock`. Only the name table files that ports add are left out: a new row cannot change an older result.

## The classes

| Class | Its one job |
| --- | --- |
| **Rewriting** (`src/Rewrite`) | |
| `Rewriter` | Runs the rules over the extension. Holds the list of rules. |
| `Rewritten` | The result: files, paths and edits. |
| `ExtensionTree` | The extension at one commit: files, parsed code, classes. |
| `SourceFile` | One parsed file. |
| `NamespaceBlock` | The part of a file under one namespace line, with its imports. |
| `ClassDeclaration` | One declared class, interface or trait. |
| `Layout` | Reads `config/layout.json`: what comes in, where it goes, what core removed. |
| `Placement` | The core path of each file. |
| `RenameMap` | The new name of each class, function and namespace. |
| `PhpName` | Small questions about names. |
| `FileReferences` | Decides what each name in one file means, and how it is written afterwards. |
| `FileScope` | The imports and declared names of one block after the rewrite. |
| `ClassReference` | One place where a class is named. |
| `DocCommentReader` | Finds class names in doc comments. |
| `StaticCallbacks` | Tells whether a pair of class and method is a hook callback. |
| `RemovedCode` | Finds carried code that uses what core removes. |
| `OtherFiles` | Finds paths in scripts and stylesheets that no longer lead to the same file. Changes nothing. |
| `NamesInHeredocs` | Old class names in heredocs, for a person to correct. |
| `UnclearCode` | Collects the code that no rule knows, and stops the run. Reads `config/exceptions.json`. |
| `FilePaths` | Works out which file a path expression means. |
| `DeletedLines` | Deletes lines, with the blank lines that would be left over. |
| `Edit` | One change, with the rule that made it. |
| `Context` | What a rule may look at besides the file. |
| `GeneratedFiles` | Fills the two templates. |
| **Rules** (`src/Rewrite/Rules`, described in [RULES.md](RULES.md)) | |
| `Rule` | What every rule must have: an id, a purpose, and its edits. |
| `HookCallbacks`, `NamespaceLines`, `Imports`, `ClassDeclarations`, `ClassNames`, `DocCommentNames`, `NamesInStrings`, `PathLiterals`, `OldNameAliases`, `OldNameLoader`, `ClassFileIncludes` | One rule each. |
| **Names** (`src/Names`) | |
| `NameTable` | The reviewed names. |
| `NameProposer` | Proposes a name for a class that has none. |
| **Messages** (`src/Messages`) | |
| `ReferenceRewriter` | Changes references in commit messages. |
| `ReferenceChecker` | Checks the result with patterns of its own. |
| `PullRequestList` | Which numbers are pull requests. |
| **Ports** (`src/Port`) | |
| `SourceCommit` | One extension commit: message, people, changed paths. |
| `PortPlanner` | Works out a port. |
| `PortPlan` | The worked-out port. |
| `PortReport` | Shows a port as text, JSON or Markdown. |
| `ChangelogEntry` | The core changelog entry of a port. |
| `CommitVerifier` | Makes a commit again and compares. |
| `Expected` | What a commit must be, and what was checked. |
| **Import** (`src/Import`, goes away after the import) | |
| `ImportCommand` | The command `import`. |
| `ImportCheck` | What must be true before the import can run. |
| `ImportPlanner` | Makes the import. |
| `ImportPlan` | The finished import, before it is in core. |
| `ImportVerifier` | What a commit of the import, or its merge, must be. |
| `HistoryPaths` | The core path of every file that ever existed. |
| `HistoryStream` | Edits the stream between `git fast-export` and `git fast-import`. |
| **Trees** (`src/Trees`) | |
| `TreeStore` | Rewrites commits and remembers the results. |
| `StoredTree` | One remembered result. |
| **Git** (`src/Git`) | |
| `Git` | Starts git, and only the git commands its owner lists. |
| `GitResult` | What one git command returned. |
| `Checkout` | Your core checkout, and every branch and commit the tool can add to it. |
| `Workshop` | The private repository. |
| `Trailers` | Writes and reads trailers. |
| **Command line** (`src/Cli`) | |
| `Application` | Finds the command, prints the result, returns the exit code. |
| `Command` | What every command must have. |
| `Input` | Reads arguments. |
| `Result` | A command's facts and text. |
| `PullRequestText` | Puts a description into the sections of core's template. |
| `UsageError` | The command line was wrong. |
| `Doctor`, `Port`, `ListPorts`, `Verify`, `Explain`, `Rewrite`, `PullRequests` | One command each. |
| **Shared** (`src`) | |
| `Toolkit` | Builds the parts from the tooling folder. |
| `Config` | Typed access to a configuration file. |
| `Json` | Reads and writes JSON in one fixed format. |
| `ToolVersion` | The version and fingerprint. |
| `SelfCheck` | Whether the tool that runs is the committed one. |
| `ExitCode` | The exit codes. |
| `Stopped` | The tool cannot go on safely; the message says why. |

## What is deliberately not here

- **No check of the whole repository against the extension.** Core will change this code on purpose. `verify` checks one commit.
- **No rewriting of scripts and stylesheets.** One path in the real import breaks. A list is enough for that.
- **No record of core's own changes.** Git has them.
- **No guessing about changelog entries,** such as whether the text suits merchants. The tool copies or stays silent; people decide.
- **No check of `vendor/`.** Composer checks what it downloads against `composer.lock`. The tool only looks whether the parser has the locked version.
- **No warning when a conflict resolution takes in lines of a change that is not ported yet.** The README tells you to look for it.
- **No list of exceptions that match nothing any more.** Such a row does nothing: it holds for one line of one file, and that line is gone.
- **No pushing, no pull requests, no bot.**
- **No framework.** Each command is a class with one method that does the work.
