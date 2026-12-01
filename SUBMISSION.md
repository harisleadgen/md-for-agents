# Submit mdgate to WordPress.org

**Status:** Ready to upload. The only remaining step is your WordPress.org login.

GitHub release with the same zip: https://github.com/harisleadgen/mdgate/releases/tag/v0.2.0

## What you need

- A WordPress.org account. Register at https://login.wordpress.org/register.
- The plugin zip: `dist/mdgate-0.2.0.zip`.
- A browser session logged in to WordPress.org.

The submission form requires your account. The plugin review team links the plugin to the account that submits it.

## Before you submit

The package is ready:

| Item | Value |
|---|---|
| Plugin name | `mdgate` |
| Slug | `mdgate` (available) |
| Version | `0.2.0` |
| Tested up to | `7.1` |
| Requires PHP | `7.4` |
| License | GPLv2 or later |
| Zip | 52,306 bytes |
| Plugin Check | No errors |
| Readme validator | No warnings |

The plugin name produces `https://wordpress.org/plugins/mdgate`. You cannot rename the slug after approval.

Readme validator result: notes only. Contributors, screenshots, and a donate link are optional.

## Submit

1. Log in at https://login.wordpress.org/?redirect_to=https%3A%2F%2Fwordpress.org%2Fplugins%2Fdevelopers%2Fadd%2F.
2. Open https://wordpress.org/plugins/developers/add/.
3. Enter the plugin name: `mdgate`.
4. Paste this description:

   > Serve clean Markdown to AI agents at .md URLs, with agent search, llms.txt, analytics and export.

5. Upload `dist/mdgate-0.2.0.zip`.
6. Confirm that you have read the guidelines.
7. Submit the form.

The review takes 1 to 10 days. The team aims to review new plugins within 5 business days.

## If the review team asks for changes

- Reply from the original review email. Do not start a new thread.
- Update the zip on the submission page.
- Run Plugin Check and the readme validator again before you reply.

## After approval

You will receive access to the Subversion repository:

```text
https://plugins.svn.wordpress.org/mdgate
```

Upload the runtime files to the repository root:

```bash
svn co https://plugins.svn.wordpress.org/mdgate mdgate-svn
cd mdgate-svn
cp -R ../mdgate/{mdgate.php,uninstall.php,readme.txt,LICENSE,index.php,includes,admin,assets,languages} trunk/
svn add trunk/*
svn ci -m "Add mdgate 0.2.0"
svn cp trunk tags/0.2.0
svn ci -m "Tag mdgate 0.2.0"
```

Keep the main plugin file and `readme.txt` at the root of `trunk/`. Do not put them in a subfolder.

Add the plugin icon, banner, and screenshots to the top-level `assets/` folder in SVN, not to the zip:

- `icon-128x128.png`
- `icon-256x256.png`
- `banner-772x250.png`
- `banner-1544x500.png`
- `screenshot-1.png` and matching captions in `readme.txt`

## Optional before submission

- Add your WordPress.org username to `Contributors:` in `readme.txt` if you want contributor credit. The submitting account is linked automatically.
- Add screenshots and a banner. The readme validator reports these as notes, not warnings.
- Add a donate link if you want one.

## Current plugin links

- Plugin URI: https://rankonaisearch.com/
- Author URI: https://rankonaisearch.com/
- Search documentation: https://wordpress.org/plugins/mdgate/

The “Visit plugin site” link on the directory page comes from the `Plugin URI` header. It now points to your homepage.
