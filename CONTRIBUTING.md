# Contributing to WordPress MCP Connector

Thank you for your interest in contributing! This document provides guidelines and instructions for contributing to the project.

## Code of Conduct

- Be respectful and inclusive
- Provide constructive feedback
- Report security issues privately
- Respect intellectual property

## How to Contribute

### Reporting Bugs

1. **Check existing issues** - Avoid duplicate reports
2. **Provide details:**
   - WordPress version
   - PHP version
   - Browser/client information
   - Steps to reproduce
   - Expected vs. actual behavior
3. **Include error logs** if available

**Report here:** https://github.com/amirjahfar1/wordpress-mcp-connector/issues

### Suggesting Features

1. **Check existing issues** on GitHub
2. **Describe the feature:**
   - What problem does it solve?
   - How would it work?
   - Any alternative approaches?
3. **Provide use cases**

### Submitting Pull Requests

#### Set up

```bash
git clone https://github.com/amirjahfar1/wordpress-mcp-connector.git
git checkout -b feature/your-feature-name
```

There are no dependencies to install. Put the folder in `wp-content/plugins/` of a test site with WordPress 6.9 or newer.

#### Code standards

- WordPress coding style, like the files around your change
- Works on PHP 7.4
- Check permissions for the object being changed, not only a general capability

#### Commit Message Format

```
<type>: <subject>

<body>

<footer>
```

**Types:**
- `feat:` New feature
- `fix:` Bug fix
- `docs:` Documentation only
- `style:` Code style changes
- `refactor:` Code refactoring
- `test:` Tests
- `chore:` Build/dependencies

**Example:**
```
feat: add widget management abilities

Add new abilities for retrieving and updating widget settings.
Includes sidebar listing and widget option management.

Fixes #123
```

#### Testing

1. `php -l` on every changed file
2. Run the changed abilities on a test site and look at the result on the page
3. No new entries in the WordPress debug log

#### Creating Pull Request

1. **Push to your fork**
2. **Open PR on GitHub**
3. **Provide description:**
   - What changes?
   - Why these changes?
   - How to test?
   - Closes #issue_number

## Development Guidelines

### Adding new abilities

New abilities belong to a module. Declare it once and register each ability with a toggle; the settings card, the enabled check and the advice for AI clients follow from that. `includes/activity-abilities.php` is the shortest example.

```php
WMC_Tool::module( array(
	'id'      => 'example',
	'title'   => 'Example',
	'icon'    => '🧩',
	'toggles' => array(
		'read' => array( 'label' => 'Read Examples', 'desc' => 'What it reads.', 'badge' => 'read' ),
	),
	'prompt'  => 'When to use these tools.',
) );

add_action( 'wmc_register_tools', function () {
	WMC_Tool::register( 'wmc/new-ability', array(
		'label'       => 'New Ability',
		'description' => 'What it does and when to use it.',
		'properties'  => array( 'post_id' => array( 'type' => 'integer', 'description' => 'Post ID.' ) ),
		'required'    => array( 'post_id' ),
		'readonly'    => true,
		'toggle'      => array( 'example', 'read' ),
		'permission'  => function ( $input = array() ) {
			return current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) );
		},
		'execute'     => 'my_callback',
	) );
} );
```

- Load the new file in `wordpress-mcp-connector.php`.
- Always set `readonly` or `destructive`.
- Return `WMC_Tool::error()` with a next step when something is wrong.
- If undo cannot restore what the ability changes, add its name to `WMC_History::NO_UNDO`.

[CLAUDE.md](CLAUDE.md) has the rules for the older files, versions and releases.

## Documentation

- Add a new ability to the tool list in README.md and update the counts
- Add it to the skill it belongs to
- Update CHANGELOG.md

## Reporting Security Issues

⚠️ **Do NOT open public issues for security vulnerabilities**

Email security concerns to: amirjahfar@gmail.com

Include:
- Description of vulnerability
- Steps to reproduce
- Potential impact
- Suggested fix (if any)

## Review Process

A maintainer reviews the code, tries it on a test site and merges it.

## Community

- **Issues:** Report bugs and request features
- **Pull Requests:** Submit code contributions

## License

By contributing, you agree that your contributions will be licensed under the GPL-2.0-or-later license.

---

Thank you for helping improve WordPress MCP Connector! 🙏
