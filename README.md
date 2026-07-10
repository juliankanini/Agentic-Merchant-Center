# Agentic Merchant Center

Agentic Merchant Center is a WordPress/WooCommerce plugin that provides one merchant-facing admin center for AI-agent readiness, Markdown/LLM endpoints, MCP/OAuth control, WebMCP tools, crawler visibility, and WooCommerce UCP commerce.

The plugin entrypoint is `agentic-merchant-center.php`. Bundled implementation modules live in `vendor/` and are loaded behind one top-level WordPress admin menu named **Agentic Merchant**.

## Included modules

The source bundle includes:

- Easy MCP AI 1.5.0
- Shopping Agent with UCP 1.0.11
- WebMCP Bridge 1.6.0
- Mescio for Agents 1.6.9
- AI-Ready WP 4.1.0
- VigIA 1.10.2
- WP Markdown for Agents

## Getting started

### Requirements

- WordPress 6.0 or newer
- PHP 8.0 or newer
- WooCommerce 5.0 or newer for the store commerce/UCP features

### Installation

1. Deactivate any standalone versions of the bundled source plugins in WordPress.
2. Copy this repository folder into `wp-content/plugins/agentic-merchant-center`.
3. Activate **Agentic Merchant Center** from the WordPress Plugins screen.
4. Open **Agentic Merchant** in the WordPress admin.
5. Save **Settings > Permalinks** once so the bundled endpoints are refreshed.
6. Configure the plugin tabs from left to right.

No Node, Composer, or build step is currently required by the checked-in source.

## Local checks

Run the repository checks before pushing:

```bash
git status --short
test -f README.md && test -f CHANGELOG.md && test -f .github/workflows/ci.yml && test -f .github/workflows/release.yml
ruby -e 'require "yaml"; Dir[".github/workflows/*.yml"].each { |workflow| YAML.load_file(workflow); puts "validated #{workflow}" }'
find . -path './.git' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
```

## CI

The CI workflow runs on pushes and pull requests. It verifies that required repository files exist and that checked-in workflow files are syntactically valid YAML.

## Releases

A GitHub release is generated automatically when a version tag such as `v0.1.0` is pushed. The release notes are generated from the commit history for that tag.

To create the first release after pushing this branch:

```bash
git tag -a v0.1.0 -m "v0.1.0"
git push origin v0.1.0
```
