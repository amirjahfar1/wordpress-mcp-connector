# Installing WordPress MCP Connector

New to this? [SETUP.md](SETUP.md) explains every step.

## Requirements

- WordPress 6.9 or newer
- PHP 7.4 or newer
- HTTPS (needed for signing in and for Application Passwords)
- An administrator account

## Install

1. Download **wordpress-mcp-connector.zip** from the [latest release](https://github.com/amirjahfar1/wordpress-mcp-connector/releases/latest). Do not use "Source code" or a ZIP of the main branch.
2. **Plugins > Add New > Upload Plugin**, choose the ZIP, **Install Now**, **Activate**.

By FTP: unpack the ZIP and upload the folder `wordpress-mcp-connector` to `/wp-content/plugins/`, then activate it.

## Connect

Open **MCP Connector > Connection** in wp-admin and choose your app.

- **Claude (website, desktop, phone):** press **Allow sign-in**, copy the address, add it in Claude under **Customize > Connectors > Add custom connector** and press **Allow**.
- **Claude Code, Cursor, VS Code and others:** name the connection, press **Create connection** and paste what the page shows into your app ([details](SETUP.md#step-2--connect-your-app)).

Every app gets its own connection. **Disconnect** on the same page removes one of them.

## Choose what the AI may do

The **Tools** tab turns tools on and off. Start from *Only read*, *Everyday work* or *Full control*. Risky tools, such as running PHP or installing plugins, are off until you enable them.

## Check that it works

Ask the AI: "List the last 5 posts on my site."

- **No tools:** press **Test the connection** on the Connection tab, then restart the AI client.
- **401:** create a new connection and remove the old one.
- **A tool is disabled:** enable it on the Tools tab of MCP Connector.
- **Plugin does not activate:** update WordPress or PHP.

## Update

New releases appear on the **Plugins** screen, and automatic updates are on by default. From 3.9.0 or older, see [Updating](README.md#updating).

## Remove

Deactivate and delete the plugin under **Plugins**. This removes the activity log, the undo history and the sign-ins of AI apps. Connections with a password stay listed under **Users > Profile > Application Passwords**; disconnect them first. Your tool settings, redirects made with the plugin and SEO data stay in the database. Backups stay in `wp-content/uploads/wmc-backups/`; delete that folder yourself, because it holds a copy of your database.
