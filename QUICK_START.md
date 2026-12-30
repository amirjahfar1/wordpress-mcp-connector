# Quick start

Install and connect first: [INSTALL.md](INSTALL.md), or [SETUP.md](SETUP.md) with every step explained.

## Just ask

You do not need tool names. For example:

- "Write a draft post about our summer sale."
- "Build a landing page for the new course." (Elementor)
- "Which products are low in stock?"
- "Set the SEO title and description of the About page."
- "What did you change today?" and "Undo that."

New posts and pages are drafts unless you ask to publish.

## Turn tools on and off

**MCP Connector > Tools** in wp-admin, choose the switches, **Save changes**. The AI is told when a tool is off and will ask you instead of trying another way.

## Undo

Ask the AI, or press **Details** and **Undo** under **MCP Connector > Activity**. Changes are kept for 30 days. These cannot be undone: orders and refunds, deleted media files, plugin installs, user passwords, custom PHP, WP-CLI and database replace.

## Skills

Your AI app reads the built-in guides by itself when a task needs them. In Claude Code you can also copy the folders from [`skills/`](skills/) to `.claude/skills/`. The list is in the [README](README.md#skills).

## For developers: calling a tool over REST

Use your user name and an Application Password. Parameters go inside `input`.

Tools that only read take GET:

```bash
curl -g -u "USER:APP PASSWORD" "https://yoursite.com/wp-json/wp-abilities/v1/abilities/wmc/get-options/run?input[option_names][0]=blogname"
```

Tools that change something take POST:

```bash
curl -u "USER:APP PASSWORD" -H "Content-Type: application/json" -d '{"input":{"name":"My new menu"}}' "https://yoursite.com/wp-json/wp-abilities/v1/abilities/wmc/create-menu/run"
```

A list of all tools with their parameters: `https://yoursite.com/wp-json/wp-abilities/v1/abilities`

Errors have a `code` and a `message`, for example `wmc_disabled` (switched off in the settings) or `ability_invalid_input` (wrong or unknown parameter).
