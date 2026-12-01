# Submit .md for Agents to WordPress.org

**Status:** Ready to upload. Two account steps remain: enable 2FA and log in.

GitHub release with the same zip: https://github.com/harisleadgen/md-for-agents/releases/tag/v0.2.1

## What you need

- A WordPress.org account with a valid, regularly checked email. Register at https://login.wordpress.org/register.
- Whitelist `plugins@wordpress.org` in your email client.
- **2FA enabled** at https://profiles.wordpress.org/me/profile/security. The upload handler can block accounts that must use 2FA but have not enabled it.
- The plugin zip: `dist/md-for-agents-0.2.1.zip` (53,590 bytes).
- A browser logged in to WordPress.org.

Use the account that should own the plugin. The submitting account gets commit access after approval. If you use the wrong account, reply to the submission email immediately; do not resubmit.

## Before you upload

| Item | Value |
|---|---|
| Plugin name | `.md for Agents` |
| Expected slug | `md-for-agents` (available) |
| Version | `0.2.1` |
| Tested up to | `7.1` |
| Requires PHP | `7.4` |
| License | GPLv2 or later |
| Zip | 53,590 bytes |
| SHA-256 | `1dac60d55df537976b2710ff1d3b4d540608a21d4ec5e8d09d8037ae607d4124` |
| Plugin Check | No errors |
| Readme validator | No warnings; three notes (Contributors, screenshots, donate link) |

The form does **not** ask for a plugin name or description. WordPress reads both from the zip: `Plugin Name:` and `readme.txt`.

## Naming note

The `md-for-agents` slug is available. An existing plugin uses a similar “Markdown for Agents” name, so the reviewer may treat `.md for Agents` as confusingly similar. If you want to reduce that risk before uploading, choose a more distinctive display name and rebuild the zip.

## Upload

1. Log in at https://login.wordpress.org/?redirect_to=https%3A%2F%2Fwordpress.org%2Fplugins%2Fdevelopers%2Fadd%2F.
2. Open https://wordpress.org/plugins/developers/add/.
3. Tick every acknowledgement:
   - You read the FAQ.
   - The plugin complies with all Plugin Directory Guidelines.
   - You tested the plugin with Plugin Check and resolved every issue, except false positives.
   - The name is not confusingly similar to an existing plugin, project, organisation, or trademark.
   - You own the plugin or have permission to upload it.
   - The plugin has no artificial limits on included functionality.
   - You understand non-compliant submissions can be rejected.
   - You understand hosting depends on continued compliance.
4. Upload `dist/md-for-agents-0.2.1.zip`.
5. Optional **Additional Information**:

   > Plugin Check reports no errors. The readme validator reports notes only. The plugin has no external services.

6. Click **Upload**.

Only one plugin can be in the review queue at a time.

## After upload

- You receive an email titled **Successful Plugin Submission - .md for Agents**.
- The assigned slug should be `md-for-agents`. If it differs, use the one-time **change** link on the submission page before review starts. After approval, the slug cannot change.
- The first review can take 1 to 4 weeks. The Add page targets 5 business days; the FAQ and planning guide allow up to 14 business days or four weeks.
- If the team finds issues, you receive **`[WordPress Plugin Directory] Review in Progress: .md for Agents`**. Reply from that email thread with fixes or an updated zip. Do not start a new thread.
- Unresolved reviews are rejected after three months. You can resubmit later.

## After approval

You receive **.md for Agents has been approved!** with the SVN URL and public URL. Commit access is granted within about one hour.

Set the SVN password at https://profiles.wordpress.org/me/profile/edit/group/3/?screen=svn-password. Your SVN username is your WordPress.org username and is case-sensitive.

Run these commands in PowerShell from the repository parent folder. Replace the source path if your copy lives elsewhere.

```powershell
svn co https://plugins.svn.wordpress.org/md-for-agents md-for-agents-svn
Set-Location md-for-agents-svn

$src = "C:\Users\haris\Documents\Default Project\mdgate"
Copy-Item "$src\md-for-agents.php","$src\uninstall.php","$src\readme.txt","$src\LICENSE","$src\index.php" .\trunk
Copy-Item "$src\includes","$src\admin","$src\assets","$src\languages" .\trunk -Recurse

svn add --force trunk
svn status
svn ci -m "Add .md for Agents 0.2.1"
svn cp trunk tags/0.2.1
svn ci -m "Tag .md for Agents 0.2.1"
```

The plugin goes live as soon as you commit to SVN. Do not commit until you are ready.

Keep the main plugin file and `readme.txt` at the root of `trunk/`. Do not put them in a subfolder. Do not upload `build/`, `dist/`, `node/`, `tests/`, `.git/`, `.agents/`, `README.md`, `SUBMISSION.md`, or `TEST-REPORT.md`.

If you add directory art, put it in the top-level `assets/` folder, not in `trunk/assets/`:

```powershell
if (-not (Test-Path .\assets)) { svn mkdir assets }
Copy-Item "C:\path\to\art\*" .\assets
svn add --force assets
svn ci -m "Add .md for Agents directory assets"
```

## Optional before submission

- Add your WordPress.org username to `Contributors:` in `readme.txt` for contributor credit. This is recommended, but the validator reports it as a note. The submitting account is linked automatically.
- Add a `== Screenshots ==` section and put screenshots in the top-level SVN `assets/` folder after approval.
- Add a donate link if you want one.

## Current links

- Plugin URI: https://github.com/harisleadgen/md-for-agents
- Author URI: https://rankonaisearch.com/
- GitHub: https://github.com/harisleadgen/md-for-agents
- Release: https://github.com/harisleadgen/md-for-agents/releases/tag/v0.2.1

The “Visit plugin site” link comes from the `Plugin URI` header. It now points to the GitHub repository, which is plugin-specific. The `Author URI` remains your homepage.
