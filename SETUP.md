# Setup Guide — WordPress MCP Connector

This guide walks you through connecting Claude to your WordPress site, step by step. No technical knowledge is needed.

1. **Install the plugin** on your website. It gives Claude up to 288 tools to control it.
2. **Connect your app.** Claude's website, desktop app and phone app connect by signing in. Claude Code, Cursor and VS Code need one command or a few lines of config.

Only a site that runs on your own computer, used with Claude Desktop, also needs Node.js: see [the last part](#only-for-claude-desktop-with-a-local-site-nodejs).

---

## Step 1 — Get the plugin onto your WordPress site

Pick whichever of these you're comfortable with:

### Option A — Upload a ZIP from WordPress Admin (easiest)

1. Go to [github.com/amirjahfar1/wordpress-mcp-connector/releases](https://github.com/amirjahfar1/wordpress-mcp-connector/releases) and download **wordpress-mcp-connector.zip** from the latest release (not "Source code").
2. In your WordPress admin, go to **Plugins → Add New → Upload Plugin**.
3. Choose the ZIP file you downloaded, click **Install Now**, then **Activate**.

**What success looks like:** the plugin opens its Connection page right after activation.

### Option B — Upload via FTP / your host's File Manager

1. Download and unzip the plugin (or use the folder you already cloned with Git).
2. Upload the whole `wordpress-mcp-connector` folder into `/wp-content/plugins/` on your server, using FTP (FileZilla, etc.) or your hosting provider's File Manager.
3. In WordPress admin, go to **Plugins → Installed Plugins**, find "WordPress MCP Connector", click **Activate**.

### Option C — Git clone directly on the server (for developers with SSH access)

```bash
cd /path/to/wp-content/plugins
git clone https://github.com/amirjahfar1/wordpress-mcp-connector.git
```

Then activate it from **Plugins → Installed Plugins** as in Option B.

**Requirements this site must already meet** (these are about your WordPress *hosting*, nothing to install locally):

| Requirement | Minimum |
|---|---|
| WordPress | 6.9+ |
| PHP | 7.4+ |
| WooCommerce | 5.0+ (optional — only if you want WooCommerce abilities) |
| Rank Math or Yoast SEO | optional — needed for their SEO tools |
| Elementor or WPBakery Page Builder | optional — needed for their page editing tools |

Already have an older version? See [Updating](README.md#updating).

If activation fails with a version error, ask your hosting provider to update WordPress/PHP — most hosts do this from their control panel with no code involved.

---

## Step 2 — Connect your app

Open **WP Admin → MCP Connector → Connection** and choose your app.

### Claude (website, desktop and phone)

1. Press **Allow sign-in**. This is needed once per site.
2. Copy the address the page shows.
3. In Claude, open **Customize → Connectors** ([direct link](https://claude.ai/customize/connectors)), press the plus and choose **Add custom connector**. On a Team or Enterprise plan an owner does this under Organization settings.
4. Paste the address and press **Connect**.
5. Sign in to your WordPress site if asked, check the name and account, and press **Allow**.

**What success looks like:** Claude shows the connector as connected, on all your devices.

The site must be reachable from the internet over HTTPS, because Claude's servers open the connection. A site on your own computer cannot be connected this way.

### Claude Code

1. Give the connection a name, such as "Office laptop", and press **Create connection**.
2. Copy the command and run it in a terminal.
3. Start Claude Code again.

Or without a password, once **Allow sign-in** is on: `claude mcp add --transport http mysite https://yoursite.com/wp-json/mcp/mcp-adapter-default-server`, then type `/mcp` in Claude Code and sign in.

### Cursor and VS Code

Create a connection as above. The page shows the lines to add and which file they belong in.

**The password in a command or config is shown only once.** Keep such files out of shared folders and out of Git.

---

## Step 3 — Try it

Ask something simple, such as *"List the last 5 posts on my WordPress site."*

**What success looks like:** real posts from your site. The call also appears under **MCP Connector → Activity**.

---

## Only for Claude Desktop with a local site: Node.js

Here the connection runs through a small program (`@automattic/mcp-wordpress-remote`) that needs Node.js 18 or newer on your computer. The same config works for other apps that cannot connect to an address directly.

1. Check whether you have it: open a terminal and run `node -v`. A version number means yes.
2. If not, install the **LTS** version from [nodejs.org](https://nodejs.org) and open a new terminal window.
3. Under **Connection**, choose **Claude Desktop, local** and create a connection.
4. In Claude Desktop, open **Settings → Developer → Edit Config** and add the lines. Keep servers that are already listed.
5. Quit Claude completely and open it again.

### What's a terminal, and how do I open one?

A terminal is a text window where you type commands instead of clicking buttons.

- **Windows:** Press the **Start** key, type `PowerShell`, press Enter.
- **Mac:** Press `Cmd + Space`, type `Terminal`, press Enter.

A command is meant to be typed (or copy-pasted) into this window, followed by Enter.

---

## Troubleshooting

**"Abilities not showing up in Claude"**
- Press **Test the connection** under **MCP Connector → Connection**. It names the problem and the fix.
- Restart the app after any change to its config file; it only reads it on startup.
- Confirm the plugin is Active at **WP Admin → Plugins**.

**`npx` hangs or fails to download the package**
- Check your internet connection, or a corporate firewall/proxy may be blocking `registry.npmjs.org`.
- Try running the command by hand to see the real error:
  ```powershell
  npx -y @automattic/mcp-wordpress-remote@latest
  ```

**"Authentication failed" / "401 Unauthorized"**
- A connection's password is shown only once. Create a new connection and remove the old one.
- Some security plugins switch off Application Passwords, and some servers drop the sign-in header. The Connection page tells you which.
- If you signed in, the connection may have been removed on the site. Connect again.

**"'node' is not recognized..." even after installing Node.js**
- You likely still have the old PowerShell window open. Close it completely and open a new one.
- If it still fails, restart your computer once — this fully refreshes Windows' PATH.

**"WooCommerce abilities not working"**
- Confirm WooCommerce is installed and active.
- Check **WP Admin → MCP Connector** that the WooCommerce ability group is toggled on.

**Plugin activation fails with a version error**
- Your host's WordPress or PHP version is below the minimum in the table above — this is a hosting setting, not something to fix locally. Contact your host or use their control panel to update.

**Quick diagnostic endpoint**

```
https://yoursite.com/wp-json/wmc/v1/diagnose
```

In a browser this answers "401", which already shows that the plugin is active; "404" means it is not. With your user name and Application Password it returns the versions and the number of abilities:

```bash
curl -u "USER:APP PASSWORD" https://yoursite.com/wp-json/wmc/v1/diagnose
```

---

## Note for contributors (not needed for normal use)

If you're modifying the plugin's PHP code itself, see [CONTRIBUTING.md](CONTRIBUTING.md). There is nothing to install with Composer.
