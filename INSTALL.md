# Installing WordPress MCP Connector

New to this? [SETUP.md](SETUP.md) explains every step, including Node.js.

## Requirements

- WordPress 6.9 or newer
- PHP 7.4 or newer
- HTTPS (WordPress needs it for Application Passwords)
- An administrator account

## Install

1. Download **wordpress-mcp-connector.zip** from the [latest release](https://github.com/amirjahfar1/wordpress-mcp-connector/releases/latest). Do not use "Source code" or a ZIP of the main branch.
2. **Plugins > Add New > Upload Plugin**, choose the ZIP, **Install Now**, **Activate**.

By FTP: unpack the ZIP and upload the folder `wordpress-mcp-connector` to `/wp-content/plugins/`, then activate it.

## Connect

1. Open **MCP Connector** in wp-admin.
2. Choose an administrator, click **Generate** and copy the JSON.
3. Add it to your AI client ([how](SETUP.md#step-4--add-the-config-to-claude)) and restart the client.

The connection uses a WordPress Application Password. Remove it under **Users > Profile > Application Passwords** to disconnect.

## Choose what the AI may do

The same page turns tools on and off. Risky ones, such as running PHP or installing plugins, are off until you enable them.

## Check that it works

Ask the AI: "List the last 5 posts on my site."

- **No tools:** restart the AI client and check that the plugin is active.
- **401:** generate a new password; the user name must match exactly.
- **A tool is disabled:** enable it on the MCP Connector page.
- **Plugin does not activate:** update WordPress or PHP.

## Update

New releases appear on the **Plugins** screen, and automatic updates are on by default. From 3.9.0 or older, see [Updating](README.md#updating).

## Remove

Deactivate and delete the plugin under **Plugins**. This removes the activity log and the undo history. Your tool settings, redirects made with the plugin and SEO data stay in the database. Backups stay in `wp-content/uploads/wmc-backups/`; delete that folder yourself, because it holds a copy of your database.
