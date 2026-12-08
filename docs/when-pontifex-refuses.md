# When Pontifex refuses, and what to do

Pontifex refuses things. Often. That is deliberate, and it is the main reason
to trust it with a live site.

This page exists because a refusal and a bug look identical from the outside.
Both stop you getting what you wanted. The difference is that a bug means
something is broken, while a refusal means Pontifex has spotted something that
would have hurt you and has stopped before doing it.

The distinction matters because the obvious way round several of these
refusals is to switch off the thing that made them — and for a few of them,
that is how you lose a site.

**How to use this page.** Find the message you saw, or the situation you are
in. Each entry tells you what actually happened, whether the refusal is
protecting you or is something you can legitimately fix, what to do, and —
often the most useful part — the wrong thing you would reasonably have tried.

---

## Before anything else: three facts that explain most confusion

### 1. The admin screens do not show you the real message

This is the single biggest source of "Pontifex just says it failed and I don't
know why".

When something goes wrong during a backup or restore, the WP-CLI command
prints the actual reason. The admin screens almost always do not — they show a
short, generic sentence instead:

> The backup could not be completed. Check the Pontifex log for details.

> The restore failed, so your site was automatically rolled back to its state
> before the restore. Check the Pontifex log for details.

That one is worth reading closely, because there are three versions of it and
they do not mean the same thing: the site was put back exactly, the site was put
back but Pontifex could not account for every file it had added, or recovery
itself failed. See [section 3](#3-your-database-is-protected-on-a-failed-restore-your-files-are-not).

The real message went to the log. **If you are working in the browser and hit
a failure, the log is not optional — it is the only place the answer exists:**

```
wp-content/pontifex/logs/pontifex.log
```

Older entries rotate into `pontifex.log.1` through `.log.4`. The directory is
locked down (owner-only, with an `.htaccess`), so you will need file access —
SFTP, your host's file manager, or a hosting support ticket.

Look for the most recent line containing `Admin backup failed.` or
`Admin restore failed.`

If you have shell access, running the same operation through WP-CLI is often
the fastest way to find out what is wrong, because the CLI tells you.
`wp pontifex export`, `wp pontifex import`, `wp pontifex rollback` and
`wp pontifex verify` name the reason they stopped — and, for the first three,
whether the problem is the archive, this server, or the command you typed —
then exit with a failing status. Server paths are replaced with placeholders
such as `{WP_CONTENT_DIR}`, so that output is safe to paste into a support
thread.

Two of them go further, because the state they leave things in is not obvious.
A failed export says whether there is now a backup at the output path: usually
there is not, though an archive that finished before a later step failed is
still usable. If the run was resumable it also says that `--resume` will *not*
pick it up — that is for an interrupted export, not a failed one — and names
the part-written file it stranded, if it stranded one. A failed rollback says
how many entries it had already restored, because a replay that stops partway
leaves the site half undone and nothing puts that right on its own.

### 2. "Refused" is not "broken", "could not check" is neither, and the difference matters

`verify` has four answers, not two.

**Sound** means the archive's structure is intact, every entry still matches
the fingerprint taken when it was written, and a restore would accept it.

**Broken** means something inside is damaged or unreadable. Find another copy.

**Refused** means the archive is *not* damaged — every fingerprint matched —
but a restore will not accept it, for one of two different reasons. Most
often it is structural: it would place a symbolic link outside your site, or
its contents contradict what its own header says it holds. Occasionally it is
not about the archive at all: one of its entries is larger than this build of
Pontifex will restore — a limit that is the same on every host and moves with
no server setting.

That third answer calls for the opposite of what "broken" calls for. Broken
sends you to delete the file and reach for another copy. **A refused archive
should be kept and not restored** either way — but only some of the causes
are suspicious. A structural refusal is information Pontifex never produces
on its own: find out where the file came from, and report it if you made the
archive yourself. A refusal over the size limit is not suspicious at all: it
is an honest backup, and the file needs no explanation and no replacing.

**Could not check** is the fourth, and it is not a "no" to any of the
questions above — it is Pontifex being unable to ask them. It means this host
stopped the check before it could reach sound, broken or refused, most often
because it ran out of memory partway through. Nothing was learned about the
archive either way: it is not a refusal, because Pontifex has not spotted
anything wrong with it, and it is not broken, because no integrity check
actually failed — the check simply never finished. **Keep the file exactly
as it is.** See ["Could not check: …" below](#could-not-check-).

Two checks verify still cannot make:

- It does **not** check your passphrase. An encrypted archive verifies as
  sound without one, because verify never decrypts anything.
- It does **not** check whether your host can create symbolic links, because
  the only way to establish that is to create one, and verify never writes
  anything. Use `wp pontifex doctor`, or rehearse the whole restore with
  `wp pontifex import --dry-run`.

If your server has no room, verify tells you — as a note beside a sound
verdict, never as the verdict itself. **A full disk is not a damaged backup.**

### 3. Your database is protected on a failed restore. Your files are not.

This is the most important sentence on this page.

**The database half is safe.** Pontifex builds every table under a temporary
name first, and only when all of them are ready does it swap them into place
in a single atomic step. If a restore fails at any point before that swap,
your live tables are exactly as they were. Nothing is half-written.

**The file half is not transactional in the same way.** Restoring files means
writing them over your site as it goes. If a restore fails part-way through the
files, the ones already written stay written.

**What the automatic recovery does now.** Pontifex keeps track of every file a
restore *creates* — as opposed to overwrites — and when the automatic recovery
runs after a failure it puts back what the safety archive captured **and removes
what the failed restore added**. So a plugin file your site never had, written
moments before the failure, is taken away again rather than left behind. It only
ever removes what that run itself created; anything your site wrote in the
meantime, and anything the safety archive contains, is left alone.

When Pontifex can account for every file it added, it tells you the site is back
to how it was. When it cannot — on a very large restore, or if a file would not
delete — it says so instead of claiming a clean revert. **Read which of the two
you were given.**

**There are still cases with no automatic recovery at all:**

- You passed `--no-rollback-archive`, so there is no safety archive to replay.
- The recovery itself failed — Pontifex says so plainly when this happens.
- The restore ended on a fatal error (out of memory, an exceeded time limit),
  which stops PHP outright before any recovery can run. The log says the site
  may be partially restored.

**In any of those three, look at your site before assuming it is back to
normal.** Check your plugins list for anything you do not recognise.

---

## Restoring

### "there is not enough free disk space"

> The restore was stopped before changing anything, because there
> is not enough free disk space at "…". It needs about N MB free, and only N MB
> is available. Free up some space and try again.

**Common. This is an environment problem, not a fault.**

**What happened.** Your server does not have room. Pontifex works out how much
the restore would *add* rather than the archive's total size, so restoring a
site over itself costs almost nothing while restoring a larger site onto a
small disk is caught. Before checking, it also clears away any temp files an
earlier, interrupted restore left behind, so a previous failed attempt's own
debris is never what is holding up the retry. The figure it works with is the
size your files will actually occupy once unpacked, not the smaller size they
take up inside the backup file — those two can differ by a factor of ninety on
a database-heavy backup. It still leaves your database out of the sum, because
that goes to the database server rather than to this folder, so if this refusal
fires you are genuinely short.

**Nothing has been changed** beyond clearing away another restore's own
leftover debris, as described above. This still runs before the first byte of
your site is written.

**What to do.** Free up space and try again. Old archives elsewhere on the
server, other sites' logs, and your host's own temp directories are usually
where the space went.

**What not to do.** Do not delete the contents of `wp-content/pontifex/rollback/`
to make room. Those are the safety archives — the undo history for exactly the
operation you are about to run. Freeing space by deleting your only way back is
a bad trade.

**In the browser:** you will see the generic "rolled back" message instead.
Check the log.

### "this host could not create a test symlink"

> This backup contains N symbolic link(s), but this host could not
> create a test symlink in "…", so restoring it would overwrite files and then
> fail partway through, leaving neither the old site nor the archive's…

**Fairly common on shared hosting. An environment problem.**

**What happened.** Your backup contains symbolic links — shortcuts that point
at another file. Many hosts switch off PHP's ability to create them. Without
this check, the restore would have overwritten a good deal of your site and
then stopped dead at the first link, leaving you with a mixture.

Pontifex tests the actual directories the links would land in, not just the
site root, because hosts often allow links in `uploads` but not elsewhere.

**Nothing has been changed** beyond one test link, created and removed again.

**What to do.** Ask your host to allow `symlink` — it is usually listed in a
PHP setting called `disable_functions`. Or restore onto a host that allows it.
You can check in advance with `wp pontifex doctor`, which reports symbolic-link
support as a warning before you need it.

**What not to do — and this is the trap.** `--allow-unsafe-symlinks` looks like
the answer and is not. That flag controls *where links are allowed to point*,
not *whether your host can create them at all*. It will not help here, and you
will have switched off a genuine security protection for nothing.

### "this host is missing … so that comparison cannot be done"

> The restore was stopped before anything was written. This
> destination filesystem treats filenames that differ only in letter case as
> the same file, and safely checking that every symbolic link this backup
> declares stays inside the site depends on comparing filenames the same way
> this filesystem does — but this host is missing …, so that comparison
> cannot be done.

**Uncommon, and only on a destination that folds case at all. An environment
problem, not a fault in the backup.**

**What happened.** Confirming that a symbolic link in your backup stays inside
your site means comparing filenames exactly the way this computer's own disk
would. On a filesystem that treats `Uploads` and `uploads` as the same file —
macOS and Windows both do this, Linux does not — that comparison needs two PHP
extensions, `intl` and `mbstring`. This host is missing at least one of them
(the message names exactly which), so Pontifex cannot do the comparison
safely, and refuses rather than fall back to a weaker check that a crafted
backup could talk its way past.

**Nothing has been written to your site.** This check runs immediately after
the test-symlink check above, before the free-space check and before the
restore touches a single file of yours — beyond a one-off probe file it
creates and removes again while working out whether this destination folds
case at all, the same kind of throwaway test as the symlink probe above.

**Your backup is very probably fine.** This message is about what this
computer can check, not about what the archive contains — the same
distinction as "this backup could not be read, so it was not checked" further
down this page.

**What to do.** Ask whoever manages this host to enable the extension named in
the message — `intl`, `mbstring`, or both — then restore again.

**What not to do.** Deleting this backup and taking a fresh one will not help;
the backup was never the thing in question. Restoring the same file again
without changing anything on the host will fail the same way every time.

And do not reach for `--allow-unsafe-symlinks` to make it go away. It would
work — that flag returns before this check ever runs, before the readlink()
check below, and before the escape check further on. But what it switches off
is not this one gap, it is the *whole* symbolic-link confinement check — the
one described further below that stops a backup planting a link to your
`wp-config.php`. Reaching for it here trades a message about a missing PHP
extension for switching off the actual protection.

**Linux hosts never see this.** On a case-sensitive filesystem — the
overwhelming majority of WordPress hosting — every distinct spelling is
already a distinct file, no case-folding comparison is ever needed, and this
check never runs at all.

### "records its database as using the collation … which this server's database does not have"

> This backup records its database as using the collation
> "utf8mb4_ja_0900_as_cs", which this server's database does not have, so it
> cannot be restored here. The obstacle is this server's rather than the
> backup's, and a database server that supports that collation can get past it.
> This check looked only at the
> collation the backup records for the database as a whole, so a single table
> with its own, different collation could still stop a restore later.

**An environment problem, not a fault in the backup. Not common.**

**What happened.** A collation is the rule a database uses to sort and compare
text — whether "a" and "A" count as equal, say. Your backup records the one it
was taken with, and the database you are restoring onto has to know that rule
to rebuild the tables. This one does not. Which servers lack which collations
varies; a very new MySQL can have collations an older MySQL or MariaDB has
never heard of, and the language-specific ones are the usual cases. It is not
true that every move between those two products hits this.

**Nothing has been changed.** Pontifex asks before it checks or restores a single entry,
so neither your files nor your database were touched. Previously the same
backup was accepted by `verify` and then failed part-way through a restore with
a raw database error; asking up front is what changed.

**This is not a verdict on your backup.** `verify` reports it as "could not
check", not as broken, because the obstacle is this server's and the check
stopped before it looked at a single entry. Nothing has been found wrong with
the file, and nothing has been confirmed about it either. Keep it, and check it
again once it is on a server that has the collation.

**What to do.** Restore onto a database server that has the collation named in
the message — usually a newer version of the same kind of server, or the kind
the backup came from.

**What not to do.** Do not delete the backup, and do not edit the collation out
of the archive or the SQL inside it: that is silently converting your data's
sorting rules, which is exactly what Pontifex declines to do for you.

**What this check does not cover.** It looks only at the collation the backup
records for the database as a whole. A single table or column can carry its own
collation, written only inside that table's definition, and Pontifex does not
read it here. If one such table has a collation this server lacks, the restore
will still stop when it reaches that table. Your live tables are untouched in
that case — the tables are built as temporary copies first.

### "This backup's entries are compressed with zstd (codec id 0x0002), and this server cannot unpack them"

> This backup's entries are compressed with zstd (codec id 0x0002), and this
> server cannot unpack them. The zstd PHP extension (ext-zstd) is required for
> codec 0x0002 but is not loaded. The backup is not damaged — it will restore
> on a server that can.

**Likely the first thing you meet when moving a site to a new server. An
environment problem, not a fault in the backup.**

**What happened.** Pontifex compresses a backup with zstd when the server
making it has the `zstd` PHP extension, and with gzip when it does not. The
choice is made once, by the server that writes the backup. A backup written by
a server that has the extension can therefore only be unpacked by a server that
has it too, and this server does not. Verify reports this in advance, as a note
beside its verdict — "the backup is fine, but this server could not restore it
right now" — so you find out before you start a restore rather than during it.

**Your backup is fine.** Nothing inside it is damaged; every fingerprint
matched. Only this server's PHP is missing a part.

**What to do.** Install or enable the `zstd` PHP extension on the server you
are restoring onto, or restore onto a server that already has it. Your host's
support can usually do the first; it is the same kind of request as asking for
any other PHP extension.

**What not to do.** Do not treat the backup as damaged, and do not take a fresh
export to get round it. The server that wrote this backup chose zstd because it
has the extension, so a new export from that same server is compressed the same
way and is refused the identical way here.

**In the browser:** the Verify screen shows it after "The backup is fine, but
this server could not restore it right now:".

### "a decoded size above the N-byte memory budget this host allows for a single entry"

> … a decoded size above the N-byte memory budget this host allows for a single
> entry; the largest is X, at N bytes. The backup is not damaged: it needs a
> host with more memory.

**An environment problem, not a fault in the backup. Fixed by giving the
server more memory.**

**What happened.** To restore a file, Pontifex has to unpack it, and part of
the work happens in memory. It allows a single file a quarter of PHP's
`memory_limit`, and this archive holds at least one file that unpacks to more
than that. The message names the largest one. Where `memory_limit` is `-1`
(no limit), there is no such budget and this refusal does not arise.

**Your backup is fine.** A server with a higher `memory_limit` restores it.

**What to do.** Raise PHP's `memory_limit`, or restore on a server that has
more, then check again.

**What not to do.** Do not confuse this with the 2 GB refusal in "Archive is
REFUSED: … but this build will not restore a single entry over 2 GB". That one
is a fixed ceiling inside Pontifex, and no server setting moves it; this one
is about *this server's* memory, and raising `memory_limit` is exactly what
fixes it. Reaching for a memory setting when you were told about the 2 GB
ceiling does nothing, and giving up on the backup when you were told about
this budget throws away a restore that one setting would have allowed.

**In the browser:** the Verify screen shows it after "The backup is fine, but
this server could not restore it right now:".

### "a file or folder name longer than the 255 bytes filesystems commonly allow"

> … a file or folder name longer than the 255 bytes filesystems commonly
> allow; the first is X. The backup is not damaged, but it cannot be written to
> a standard filesystem as it stands.

**Rare. The backup is undamaged; the name inside it is the problem.**

**What happened.** One or more of the files or folders in the archive has a
name longer than 255 bytes, which is the longest name most filesystems will
store. The message names the first one. Two details decide whether a name
counts. The length is measured in *bytes*, not characters, so a name written
in a script where each letter takes several bytes reaches the limit at far
fewer letters than 255. And Pontifex judges each file's or folder's own
recorded path as it is stored in the archive; it does not count the longer
temporary name a restore uses for a moment while it writes a file.

**Your backup is fine.** Nothing is damaged; the archive simply records a
name a standard filesystem cannot store.

**What to do.** Find that file or folder on the original site, shorten its
name, and take a new backup. The new backup records the shorter name and does
not hit this refusal.

**What not to do.** Do not treat the backup as damaged, and do not try the
restore again unchanged — the name is in the archive, so it fails the same way
each time.

**In the browser:** the Verify screen shows it after "The backup is fine, but
this server could not restore it right now:".

### "this process cannot see into that directory"

> The restore was stopped before anything was written. Resolving the symbolic
> link "…" (target "…") needs to look inside "…", but this process cannot see
> into that directory, so whether it holds a link cannot be established.

**Uncommon. An environment problem, not a fault in the backup.**

**What happened.** To prove that a symbolic link in your backup stays inside
your site, Pontifex follows it the way the computer would — one folder at a
time, asking at each step "is this itself a shortcut?". One of the folders
along that path has permissions that stop Pontifex looking inside it at all.
The answer it gets back, "there is no shortcut here", is indistinguishable
from "I could not look". Rather than treat silence as reassurance, it stops.

**Why this is worth stopping for.** A folder Pontifex cannot see inside could
hold a shortcut pointing anywhere at all, including out of your site and at
your `wp-config.php`. Treating "I could not look" as "nothing here" was how a
crafted backup could get a link created that this check never examined — and
the backup could even supply its own unlock, by declaring that same folder
with open permissions so the restore opened it up moments later.

**Nothing has been written to your site.** This check runs during the
before-anything-is-written preflight, alongside the other symbolic-link checks
on this page.

**Your backup may well be fine.** This message is about what this computer can
inspect, not about what the archive contains.

**What to do.** The message names the folder. Make it readable and executable
by the user PHP runs as — usually your web server user — and restore again. On
most hosts that means `chmod 755` on that folder, or asking whoever manages
the host to correct its ownership.

**What not to do.** Do not delete the backup and take a fresh one; the backup
was never the thing in question. And do not reach for
`--allow-unsafe-symlinks`, for exactly the reason given in the entry above —
it does not switch off this one check, it switches off the whole confinement
guard.

**One limit worth knowing.** If `open_basedir` is what is hiding the folder
rather than its permissions, Pontifex cannot tell that apart from the folder
simply not existing, and you will not see this message. The containment rule
still judges where the link finally lands, so an escape is still caught — just
not by this particular check.

### "resolving its target … reaches an existing link on disk, but readlink() is not available"

> Cannot check the symbolic link "…": resolving its target "…" reaches an
> existing link on disk, but readlink() is not available on this host, commonly
> because it is listed in disable_functions. Where that link points cannot be
> established, so the restore is refused rather than risk writing outside your
> site.

**Uncommon, and specific to hosts that have disabled `readlink`. An environment
problem, not a fault in your backup.**

**What happened.** Deciding whether a symbolic link in your backup is safe
sometimes means reading the target of a link that is *already* on disk at the
destination — for instance, from an earlier, partial restore. Reading a link's
target needs PHP's `readlink()` function, and some hosts switch it off,
commonly through `disable_functions`. Without an answer, Pontifex cannot tell
whether the link is safe, so it fails closed rather than guess.

**Your backup is not the problem, and should not be deleted.** The archive can
be entirely sound; it is this host that cannot answer the question. Restoring
the very same file on a host where `readlink` is enabled will succeed.

**What to do.** Ask your host to remove `readlink` from `disable_functions`,
the same way you would for `symlink` (see the entry above). You can check for
this in advance with `wp pontifex doctor`.

**What not to do.** Do not assume the backup is corrupt and make a fresh one to
replace it. A new backup taken *on this same host* will run into the identical
problem the moment it tries to record a symbolic link — see
["a site that contains symbolic links cannot be backed up" below](#a-site-that-contains-symbolic-links-cannot-be-backed-up-until-it-is-enabled)
— because the cause is the host's configuration, not anything about this
particular archive.

### "both normalise to … but declare different symbolic-link targets"

> Refusing this backup: the entry paths "…" and "…" both normalise to "…", but
> declare different symbolic-link targets for it — "…" and "…".

**Rare, and a genuine problem with the backup file rather than with your site.**

**What happened.** The backup declares the same location twice, spelled two
different ways — `leak` and `./leak`, say — and gives each spelling a
different shortcut target. Those two spellings mean one and the same file, so
only one of them can survive; the backup does not say which, and Pontifex will
not guess.

**Why this is refused rather than resolved.** Pontifex used to keep only the
last of the two and check that one. The restore then wrote *both* entries, so
the one it never checked got created anyway. Refusing outright is what closes
that gap.

**Your own backups will never contain this.** Pontifex's file scanner emits
exactly one entry per real path, so this cannot arise from a backup this
plugin wrote. A backup showing this has either been damaged in a very specific
way or deliberately crafted.

**Nothing has been written to your site.**

**What to do.** If someone sent you this backup, do not restore it — tell them
what the message says. If it is your own and you have another copy, use that.
Keep the file rather than deleting it: it is evidence, and `wp pontifex verify`
will report it as refused rather than broken, which is the distinction
explained at the top of this page.

### "have spellings this destination filesystem treats as one file"

> Refusing this backup: the symbolic links "…" and "…" have spellings this
> destination filesystem treats as one file, but declare different targets —
> "…" and "…".

**Rare, and only on a destination that folds case — macOS and Windows do,
Linux does not.**

**What happened.** The backup declares two shortcuts whose names differ only in
a way this computer's disk ignores — `Hop` and `hOp`, for instance — and gives
them different targets. On this filesystem both names are the same file, so
creating the second would silently replace the first. Which one you would end
up with is not something the backup settles, so Pontifex refuses instead of
picking one.

**What made this worth fixing.** Before, the restore created both in turn, the
last one quietly won, and the restore reported success. You would have been
told everything was fine while your site held a shortcut you never chose.

**Nothing has been written to your site.**

**What to do.** The same as the entry above: do not restore a backup someone
sent you that does this, keep the file rather than deleting it, and use
another copy if you have one.

**Linux hosts never see this.** On a case-sensitive filesystem the two
spellings are simply two different files, both are created, and there is
nothing to decide.

### "refusing symlink … Re-run with --allow-unsafe-symlinks only if you trust this archive"

**Uncommon in ordinary use. This one is protecting you, and you should take it
seriously.**

**What happened.** A symbolic link in the archive points somewhere it should
not — outside your site, at your `wp-config.php`, or into Pontifex's own
storage. Written to disk, such a link turns an ordinary web request into a way
to read your database password and security keys.

The trick usually needs two links working together, so no single one looks
wrong on its own. Pontifex resolves the whole set the way the operating system
would, before writing anything.

**Nothing has been changed.**

**What to do.** If you did not create this archive yourself, **do not restore
it**. This is what the check is for. Find out where the file came from.

If you did create it, from a site whose layout you control — a deliberately
symlinked uploads directory, for instance — then `--allow-unsafe-symlinks` on
`wp pontifex import` is what it is for. Use it only when you know which link is
being refused and why. There is no way to use it from the admin screens: the
browser path always enforces confinement on a forward restore.

**You do not need that flag to get your site back.** Recovery after a failed
restore, and `wp pontifex rollback`, replay a safety archive — Pontifex's own
snapshot of *this* site, taken minutes earlier, not an archive from anywhere
else. Those replays no longer refuse a link whose recorded target is an
absolute path; they skip that one link, finish the rest, and name what they
skipped. See the entry below. Reaching for `--allow-unsafe-symlinks` to
un-stick a recovery is neither necessary nor safe.

**What not to do.** Do not reach for the flag to make the message go away. Of
ten hostile archive shapes tested against an earlier version, eight wrote their
links successfully and five handed back the contents of `wp-config.php`.

### "could not be re-created, because its recorded target is an absolute path"

> 1 symbolic link could not be re-created, because its recorded target is an
> absolute path: wp-content/uploads/media -> /mnt/shared/media.

**Not a refusal — this one tells you what did *not* happen inside something
that otherwise succeeded.**

**What happened.** Your site contains a symbolic link whose target is an
absolute path, such as `wp-content/uploads/media -> /mnt/shared/media`. That
is an ordinary hosting arrangement, not a fault. Recovery after a failed
restore, and `wp pontifex rollback`, both replay a safety archive, and the
confinement rule refuses any absolute link target — because for a backup from
somewhere else, an absolute target is not confined to your site at all.

Applied to a safety archive that rule was wrong, and it used to abort the whole
recovery: the site had absolute links, so its own snapshot could never be
replayed, and the remedy the failure message named — rollback — failed for the
same reason. Pontifex refused its own undo.

Now the replay skips that one link, completes everything else, and names what
it skipped.

**What this means for your site.** A restore only ever overwrites and creates;
it never deletes. So the link is almost certainly still on disk exactly as it
was, and nothing needs doing. The exception is if the restore that failed had
already overwritten that particular link — then it is still pointing wherever
that backup put it, and the message is telling you which one to check.

**What to do.** Look at each link the message names. If it points where you
expect, there is nothing to do. If it does not, re-create it yourself — this
is one link, and you know where it should point better than any backup does.

**Why a recovery that skips something reports a merge.** Where a recovery would
otherwise report putting your site back exactly, a skipped link means it cannot
prove that, so it reports having *merged* instead. That distinction is
deliberate: a recovery that quietly claimed to be exact while leaving one thing
unaccounted for would be worse than one that says so.

### "does not match a sanctioned shape" and other database refusals

**Only with a corrupt or hostile archive. Protecting you.**

**What happened.** An archive carries the SQL needed to rebuild your database.
Before running any of it, Pontifex checks that each statement begins exactly as
one of three permitted forms, all naming the temporary table it built itself.
Anything else is refused.

This exists because a backup file is just a file. Without the check, an archive
could carry one extra statement that changed an administrator's password, and
restoring it would hand over the site. That was demonstrated against a real
database before the check was added.

**Your live tables are untouched** — this happens while building the temporary
copies. But **your files have already been restored** by this point, because
files are written before the database. Your site is a mixture.

**What to do.** Do not restore this archive. Establish where it came from. If
it is your own and this happens, the file is damaged — use an older backup.

**What not to do.** Do not extract the SQL and run it by hand with
`wp db query`. That is precisely the outcome the check prevents, performed
manually.

### "it is not part of this site, whose tables begin with…"

> Refusing to restore table "wpb_options": it is not part of this site, whose
> tables begin with "wpa_". A backup can only replace the site it belongs to.
> Nothing has been changed.

**Rare, and one of the more serious refusals on this page.**

**What happened.** Some hosting plans put several WordPress sites in one
database, keeping them apart only by giving each site's tables a different
name prefix (`wpa_options`, `wpb_options`). Before staging any table from the
archive, Pontifex works out the archive's own source prefix and checks that
every table it stages begins with the live database's prefix — rewriting the
table names to match first, when the two genuinely differ (see below). This
table did not belong under either.

**Refusing is the last resort, not the first answer.** Pontifex tries two
things before it ever reaches this refusal. First, the prefix recorded in the
archive's own provenance — every archive written by a current Pontifex
carries one. Failing that, a prefix worked out from the archive's own table
names: `wp_options`, `wp_posts` and the rest of a normal WordPress install all
share one leading run, and that shared run is taken as the prefix, provided
it genuinely is shared by every table the archive holds — so a plugin table
such as `wp_myplugin_options` cannot narrow it down to `wp_myplugin_`, because
that narrower run is not shared by the archive's own `wp_posts`. Either route
lets a genuinely different, but legitimate, prefix be rewritten onto this
site automatically, with nothing for you to do. **This message only appears
once both have been tried and neither could account for the table.**

**Pontifex never produces an archive like this** in the ordinary case. A
backup Pontifex writes always carries this site's own table names sharing one
prefix, so once both recovery routes above have failed, this file either
genuinely belongs to a different WordPress installation or has been altered
to claim one it does not own. **Keep it, and do not delete it** — the same
advice as the [symlink refusal above](#refusing-symlink--re-run-with---allow-unsafe-symlinks-only-if-you-trust-this-archive):
a refused archive is undamaged, and its existence is information. Find out
where the file actually came from before doing anything else with it.

**Nothing has been changed.** This is checked before the table is staged and
before any SQL runs.

**The legitimate case this can still catch.** One narrow case remains, and it
needs an old archive: one written before Pontifex recorded a source prefix at
all (a field the archive format added in v1.1; every archive from a current
Pontifex has it), **and** whose own table names cannot establish one shared
prefix either — for instance, a database-only backup that deliberately
excluded every recognisable WordPress core table with `--exclude-table`,
leaving only custom tables Pontifex has no core table name to anchor a prefix
to. Restoring that archive onto a site with a genuinely different prefix hits
this refusal on a backup that is genuinely yours.

**What to do.** In almost every case, nothing — Pontifex now recovers the
right prefix on its own, from the recorded value or the table names, so a
restore that would once have needed a fresh export usually just works. If you
do still hit this message, and you are confident the archive is your own, the
fix is to re-export the source site with a current version of Pontifex — the
new archive will record its own prefix directly, which is not affected by
which tables the backup includes. There is no supported way to force a
rewrite onto an old archive that carries neither the recorded field nor
table names a prefix can be derived from.

**What not to do.** Do not edit the SQL inside the archive to relabel the
tables. That reintroduces exactly the risk this check exists to close, by
hand, on your own live site.

### "the archive records a files-only scope but carries database chunks"

**Corrupt or hand-edited archive. Protecting you. Nothing has been changed.**

The archive's description of itself contradicts its contents. Pontifex will not
guess which is right. Use another backup.

### "archive declares N entries, exceeding the maximum"

**Very large sites. Nothing has been changed.**

The limit is 100,000 files and it is not adjustable — nothing in the plugin lets
you raise it. Take a narrower backup using exclusions, or split it into a
files-only and a database-only pass.

---

## Reading and opening backups

### "failed to decrypt; the passphrase is wrong or the entry has been tampered with"

**The most common refusal in the whole system.**

**What happened.** Almost always: the passphrase is wrong. Encryption cannot
tell the difference between a wrong key and altered data, so the message
covers both.

**What to do.** Try again, watching for a trailing space, a smart quote pasted
from a document, or a different keyboard layout. If you are certain the
passphrase is right and it still fails, the file has been altered or damaged —
get a fresh copy.

**There is no passphrase recovery.** If the passphrase is lost, the archive
cannot be opened. Not by you, not by anyone.

**What not to do.** Do not look for a way to decrypt it anyway. There isn't
one, and a tool that skipped the check would produce plausible-looking rubbish
and write it over your live site.

### "the passphrase is wrong: it does not unlock this encrypted backup"

**Your typing, not your backup. Nothing is damaged. Nothing has been changed.**

**What happened.** `verify` checks the passphrase before anything else, by
unlocking one entry. Every entry's fingerprint is checked before it is
unlocked, so by the time unlocking fails the bytes are known to be exactly what
was written. That leaves one explanation: the passphrase. This message is
certain, which is why it differs from the restore-time one above, which has to
allow for altered data.

**What to do.** Run `verify` again and retype the passphrase, watching for a
trailing space, a smart quote or a different keyboard layout. The backup is
intact; do not delete it or fetch another copy.

### "entry hash does not match" / "the entry has been tampered with or is corrupt"

**Protecting you. Never bypass this.**

**What happened.** A piece of the archive does not match the fingerprint taken
when it was written. The file has been damaged in storage or transfer, or
deliberately altered.

**What to do.** Get a clean copy — re-download it, or fetch it from wherever
else you keep it. If every copy fails the same way, that backup is gone. Use an
older one. This is the argument for keeping more than one.

**What not to do.** Do not go looking for a `--force` or `--skip-verify`. There
isn't one, deliberately. The fingerprint is the only thing that can tell you
whether the bytes about to overwrite your live site are the bytes you backed
up. Skipping it would not repair the archive — the damage already happened — it
would just turn a loud, safe failure into a silent one.

### "This backup could not be read, so it was not checked"

**An access problem, not a damaged backup — and the distinction matters.**

**What happened.** The file is there, but this site cannot open it. Almost
always a permissions or ownership problem: a backup written by one user and
read by another, which happens easily when some backups are taken on the
command line and others through the browser.

**Your backup is very probably fine.** Nothing about its contents has been
checked, because nothing could be read. Do not replace it, and do not go back
to an older one on the strength of this message.

**What to do.** Check the ownership and permissions of the backup file and of
`wp-content/pontifex`. The web server user needs to be able to read both. If
you have shell access, `wp pontifex verify` will often succeed where the
browser cannot, because it runs as a different user — and that succeeding is
itself the diagnosis.

### "this archive's manifest needs about N MB to open"

**Common on shared hosting with large sites. An environment problem.**

**What happened.** Opening a backup's index needs memory in proportion to how
many files it holds. There is not enough available.

Pontifex asks WordPress to raise the limit first and only refuses if that was
not enough.

**What to do.** Raise `memory_limit` on the server, or run the restore from
WP-CLI, where far more memory is usually available than in a browser request.
This is a genuine case where the admin screens can fail at something the
command line manages easily.

### "Could not check: …"

> Could not check: Entry declares 41943040 decoded bytes, exceeding the
> 10485760-byte budget for this restore. (…)
>
> This is not a verdict on the backup — no check ran to completion, so
> nothing is known about it either way. Keep the file; the problem named
> above is this host's, and once it is fixed the same archive should check
> cleanly.

**Common on shared hosting with large sites. An environment problem, and —
importantly — not a verdict of any kind.**

**What happened.** Checking a backup's integrity sometimes needs to hold one
piece of it — most often a database chunk — in memory while it is decoded,
and this host ran out before the check could finish. WordPress's own default
`memory_limit`, 40 MB, is commonly too little for anything but a small site.
This is different from ["this archive's manifest needs about N MB to open"
above](#this-archives-manifest-needs-about-n-mb-to-open): that one stops
before the check has even started; this one stops partway through it.

**Your backup is not broken, and is not refused.** Neither of those words has
been earned, because the check that would have earned either one never
finished. The identical file checked with more memory available — raising
`memory_limit`, or running from WP-CLI, where far more memory is usually
available than in a browser request — very often verifies sound.

**What to do.** Raise `memory_limit`, or run `wp pontifex verify` from the
command line rather than the browser.

**What not to do.** Do not delete the backup or treat it as damaged. If you
are scripting against `wp pontifex verify`, note the exit code: this outcome
now exits `2`, not `1` — a script that only checks for a non-zero exit will
lump this in with a genuinely broken or refused archive unless it is updated
to look at the actual code.

### "Archive is REFUSED: … but this build will not restore a single entry over 2 GB"

> Archive is REFUSED: every hash matched, so the file is not damaged — but
> Entry "wp-content/uploads/2024/huge-video.mov" declares 2200000000 decoded
> bytes, exceeding the 2147483648-byte budget for this restore. (…)
>
> This build of Pontifex will not restore a single entry over 2 GB, on any
> host — no server setting changes that. The backup is not damaged and does
> not need replacing.

**Not a fault, and not a damaged backup — a ceiling built into this copy of
Pontifex, not a fact about your archive or your server.**

**What happened.** One entry in the archive is larger than the fixed limit
Pontifex checks every entry against before it will decode it — 2 GB, compiled
into the plugin and identical on every host it runs on. The archive is not
lying about its size and nothing in it is corrupt; it genuinely holds a file
that large.

**Your backup is fine, and does not need replacing.** A fresh copy of the
same archive holds the identical file and is refused the identical way — a
re-download or a fresh export changes nothing.

**What to do.** There is currently no way to restore an entry over this
ceiling with this build. If you can, remove or shrink the file outside
Pontifex — WordPress does not usually need a single upload this large — before
your next backup, then restore the rest and add that file back by hand.
Report this if it surprises you: an entry this size in `wp-content` is
unusual.

**What not to do.** Do not look for a `memory_limit` or free-disk-space
setting to raise — this is not a host problem, and nothing on the server
changes it. Do not treat the backup as damaged; every hash matched.

**In the browser:** the Verify and Restore screens report the same Refused
outcome, worded for the screen rather than the terminal.

**Verify may name the same ceiling in different words.** The same 2 GB limit
can also come up as a note beside a sound verdict: "… a decoded size above the
N-byte limit this build of Pontifex applies to a single entry, on any host; the
largest is X, at N bytes. The backup is not damaged and does not need replacing
— no server setting changes this ceiling." That is this same limit, found in
advance rather than during the restore, and everything above applies
unchanged. This is not the memory-budget refusal under "Restoring", which
raising `memory_limit` does fix.

### "this archive is format version X.Y, but this reader supports…"

**Update Pontifex. What not to do:** do not edit the version bytes. A higher
major version means the structure changed; forcing it makes the reader
misinterpret the file rather than refuse it.

---

## Making backups

### "would produce a manifest … larger than this installation can read back"

**Large sites. Protecting you.**

**What happened.** Pontifex refuses to write a backup it would not be able to
open again. The limit is on the *index*, not the total size — so it is driven
by how many files you have and how long their paths are, not by gigabytes.

Usually the cause is a directory that does not belong in a backup: a
`node_modules` folder inside a theme, a large `vendor` directory, or thousands
of generated image thumbnails.

**Nothing has been written.** Any previous backup at that path is untouched.

**What to do.** Exclude what you do not need — `--exclude` on the CLI, or the
file exclusions box on the Backup screen. Or take the database separately
with `--db-only` and the files in a narrowed pass.

**What not to do.** Raising `memory_limit` will not help; the limit is
structural and is checked before memory is considered. Retrying with
`--resumable` will not help either — the same check runs every time. And
`--no-defaults` makes it strictly worse, because it removes the sensible
exclusions, including the one that stops your backups being inside your backup.

**This is one of the few engine messages the admin screens show you in full.**

### "have a name, or a symbolic-link target, that is not valid UTF-8"

**Unusual filenames. Protecting you.**

**What happened.** Every path inside a `.wpmig` archive is stored as UTF-8
text. That is not a Pontifex preference — it is a locked invariant of the
archive format (specification §13.2.1), which is what lets any future reader,
on any operating system, open a backup written today. A few of this site's
files or symbolic links have names that the filesystem accepted but UTF-8 does
not allow, so the format has no way to record them.

The names are shown with their unreadable bytes escaped — `caf\351.txt`, for
example. The name on disk is *not* literally that; `\351` stands for one byte
that cannot be printed. Match them by position and length rather than by
copying the escaped text.

This almost always comes from a file uploaded or created on a system using an
older encoding — Latin-1 or a Windows code page — or restored from a very old
archive. It is rare, and it is never something WordPress itself creates.

**Nothing has been written.** Any previous backup at that path is untouched.
If this happened during a restore, the restore was stopped before it changed
anything, because the safety copy it would have needed could not be made.

**What to do.** Rename them on the server. Any name your filesystem accepts
and UTF-8 allows will do; plain ASCII is safest. On Linux you can find them
with:

```bash
find wp-content -print0 | while IFS= read -r -d '' f; do printf '%s' "$f" | iconv -f UTF-8 -t UTF-8 >/dev/null 2>&1 || printf '%s\n' "$f"; done
```

That prints only the offending paths and leaves legitimate accented or
non-Latin names alone, because it tests each name against UTF-8 itself rather
than guessing from which characters it contains.

If you do not need the files in the backup, leaving them out works too —
`--exclude` on the CLI, or the file exclusions box on the Backup screen. A
glob pattern matches such a name correctly, so `--exclude='wp-content/odd/**'`
does exclude it.

**What not to do.** Do not delete them to make the backup run; a file you
cannot read the name of may still be one your site serves. And do not expect a
retry to help — the check runs every time, on every surface, including a
scheduled backup and `--resume`.

**Why Pontifex refuses instead of skipping the file.** Silently leaving a file
out would produce a backup that looks complete, verifies sound, and is missing
something you never agreed to lose. The alternative — writing the bytes anyway
— would produce an archive outside its own published format, which some future
reader would refuse to open. Refusing now, by name, is the only answer that
leaves you with an accurate picture.

### "Refusing to build an empty backup" / "no database in it"

**Protecting you. Nothing has been written.**

Your exclusions matched everything, or the database could not be read. A backup
that verifies as sound and restores nothing is among the worst things a backup
tool can produce, so Pontifex refuses to make one.

Check your exclusion patterns — note that `/**` on its own matches
everything. Both `wp pontifex export` and the Backup screen now report how
many entries each active pattern excluded, including `0` for one that
matched nothing, which is the fastest way to find the one that ate
everything.

### "path is not readable; check filesystem permissions"

**Common. An environment problem.**

A file or directory could not be read, so the backup would have been silently
incomplete. Pontifex stops rather than quietly skipping it.

**In the browser the one thing you need — which path — is only in the log.**

**What to do.** Fix the permission, or exclude the path deliberately if it is
something you do not need.

**What not to do.** Do not run the export as `root` to get past it. The restore
then writes files your web server cannot read, and you have turned a backup
problem into a site outage. Do not `chmod -R 777` either.

### "the source changed shape since this export started"

**Resumable backups only.**

A file was added or removed *earlier in the scan* while the backup was running
— usually an automatic plugin update or a deploy. Files *changing* is fine;
appearing and disappearing is not.

**What to do.** Delete the partial backup and start again, ideally with
automatic updates paused.

**What not to do.** Running `--resume` again will not help; the fresh scan
disagrees the same way each time.

### "a site that contains symbolic links cannot be backed up until it is enabled"

> Could not read the symbolic link "…": readlink() is not available on this
> host, commonly because it is listed in disable_functions. A site that
> contains symbolic links cannot be backed up until it is enabled.

**Uncommon. An environment problem.**

**What happened.** Your site contains a symbolic link, and recording it in a
backup means reading where it points with PHP's `readlink()` function. Some
hosts disable it, commonly through `disable_functions`. Without this check,
the backup would either drop the link silently or record it wrongly.

**Nothing has been written.** The backup stops before anything is created.

**What to do.** Ask your host to remove `readlink` from `disable_functions`.
You can check for this in advance with `wp pontifex doctor`.

**What not to do.** Do not just retry — the same check runs every time your
site still contains the link. If you do not need that link included, `--exclude`
it and the rest of the backup will proceed.

---

## "Another Pontifex operation is already running"

**The most-encountered refusal in ordinary use. Protecting you.**

Only one backup, restore or rollback may touch a site at a time. Two at once
could interleave writes into the same tables and files.

**What to do — it depends on what happened:**

| Situation | What to do |
|---|---|
| An operation genuinely is running | Wait for it |
| A CLI resumable backup was killed | `wp pontifex export --resume` |
| A browser backup was orphaned (tab closed) | Wait about two minutes; a background tick adopts it |
| A restore was killed | Wait out the fifteen-minute timeout — **and check your site is intact while you wait** |

A stalled *backup* is reclaimed automatically. A stalled *restore* is not, and
that asymmetry is deliberate: a possibly half-restored site is exactly when a
second writer must not start.

**What not to do.** Three tempting things, all wrong:

- **Deleting the lock by hand.** For a restore, that transient is the only
  thing stopping a second operation starting on a site that may be half
  restored.
- **Restarting PHP.** It will not clear the lock — that part lives in the
  database — and you will have killed the background task that was quietly
  finishing your backup.
- **Deleting the job file.** That throws away the resume position and turns a
  90%-complete backup into rubbish.

---

## Offsite destinations

### "does not match the pinned fingerprint. Refusing to connect."

**Protecting you.** The server answering is not the one you saved. Either the
server was rebuilt, or something is intercepting the connection.

Pontifex checks this *before* sending your credentials, so nothing has leaked.

**What to do.** Get the real fingerprint from the server itself, out of band —
on the server, `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`.

**What not to do.** Do not copy the fingerprint out of the error message into
your configuration. That pins whatever just answered, which is exactly what an
attacker would want. And `--insecure-host-key` switches off this protection
permanently, for every future upload of your entire database.

### "offers no connection algorithm Pontifex accepts"

**Protecting you.** The SSH server at your destination offers only algorithms
Pontifex refuses — in practice, ones built on SHA-1 or MD5, which an old or
unmaintained server may still be limited to. Pontifex stopped offering them so
that a copy of your whole database is never sent over a connection protected
by them.

The refusal happens during the opening handshake, before your password or key
is used, so nothing has leaked.

**What to do.** Update the SSH server: any OpenSSH released in the last ten
years supports algorithms Pontifex accepts. If you cannot update it, enable a
modern key exchange (such as `curve25519-sha256`), host key (such as
`ssh-ed25519`) and message check (such as `hmac-sha2-256`) in its
configuration. To see what the server offers today, run `ssh -vv user@host`
from another machine and read the lines that follow
`peer server KEXINIT proposal`.

**What not to do.** Do not look for a setting that turns this off — there is
none, by design. And moving the destination to another old server only moves
the problem: the offsite copy is meant to be safe on the way there, not only
once it arrives.

### "The upload to the destination failed … The local archive is still at …"

Read the second half. **The backup succeeded; only the copy failed.** Do not
delete the local file. Fix the connection and upload it again.

### "could not be verified: the destination holds … bytes, but the local archive is … bytes"

**Protecting you.** An upload goes to a temporary name first and is only
renamed into place once its size is checked against the local archive. This
message means the destination reported a different size than the file that
was sent — a connection that dropped partway through, without the transfer
itself reporting failure. Without this check, that partial file would have
been renamed into the archive's real name, listed as a backup, and — being
the newest thing at the destination — could evict a genuinely sound backup
from retention to make room for it.

The partial upload under the temporary name is removed automatically as part
of this refusal; nothing is left behind for retention to trip over.

**What to do.** Check the connection to the destination, then retry the
upload. The local archive this backup produced is unaffected either way —
this is the same situation as "The local archive is still at …" above, just
caught one step later.

### "finished and was verified, but the SFTP destination refused to move it into place"

**Not something a retry fixes — read it fully before doing anything.** The
upload itself succeeded and was checked byte-for-byte against the local
archive; it is sitting safely on the destination under the temporary name the
message gives you. What failed is the final step, moving it from that
temporary name to its real one, and that step fails for a reason that is
still true the next time you try: almost always, the account Pontifex
connects as does not have permission to rename (or delete) files in that
directory, even though it was able to write the temporary file in the first
place.

**What to do.** Check the destination account's permissions on the remote
directory — it needs to be able to rename and delete there, not just create
files. Once that is fixed, either re-run the export (a fresh temporary file
will be uploaded and renamed normally) or, if you would rather not upload the
archive again, rename the temporary file yourself over SFTP.

**What not to do.** Do not keep retrying the export hoping it will go through
— a permissions problem does not resolve itself between attempts, and each
retry uploads the whole archive again for no reason. And do not delete the
temporary file: it is a complete, verified copy of your backup.

---

## Two things that will not tell you they went wrong

Both are known gaps, recorded honestly rather than hidden.

**A cancelled-then-abandoned scheduled backup is silent.** If every attempt to
continue a background backup dies the same way — usually too little memory —
Pontifex eventually gives up. Nothing appears on any screen; there is only a
line in the log, and a failed entry in the transfer history. If scheduled
backups stop appearing, check the log.

**Signature checking only applies to uploads.** If your site pins a trusted key,
an uploaded backup must be signed with it. But a file copied straight into
`wp-content/pontifex/backups/` over SFTP is not checked. If you rely on
signatures, control who can write to that directory.

---

## Flags that switch off a protection

Each of these exists for a real reason. Each is also a way to hurt yourself.

| Flag | What it switches off | Reasonable when | Dangerous when |
|---|---|---|---|
| `--allow-unsafe-symlinks` | Where symbolic links may point | Your own archive, of a layout you control | Any archive you were sent |
| `--whole-site` | The boundary keeping a restore inside `wp-content` | A fresh, empty destination | A live site — it overwrites `wp-config.php` with the *source* site's database details |
| `--no-rollback-archive` | The safety archive, the automatic recovery, **and** any future rollback | A disposable staging site | A live site |
| `--no-defaults` | The sensible exclusions, including `.git` and Pontifex's own folder | You supplied your own complete list | Routine use — your backups end up inside your backup |
| `--insecure-host-key` | Checking you are talking to the right server | A private network you control | Anything over the internet |
| `--yes` | Only the confirmation prompt | Scripted runs | Interactive use on a live site |

`--dry-run` is not in this table because it is not a bypass: it skips the
prompt and every write. Note it does not run the disk or symbolic-link checks
either, so a clean dry run is not a promise a real restore will proceed.

---

## Still stuck

1. Read `wp-content/pontifex/logs/pontifex.log` — for anything that happened in
   the browser, the real reason is only there.
2. Run `wp pontifex doctor` if you can. It checks your environment and reports
   problems before they bite.
3. Run `wp pontifex diagnostics` to produce a support bundle. Check what it
   contains before attaching it anywhere public.
4. Open an issue: https://github.com/7Duckie/pontifex/issues

If you are in the middle of a failed restore and unsure whether your site is
intact: the database is almost certainly fine — that half is protected. Check
the files, particularly your plugins and themes directories, for anything that
does not belong.
