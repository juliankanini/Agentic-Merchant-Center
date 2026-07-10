# Agentic Merchant Center

Agentic Merchant Center is ready to host the source extracted from `agentic-merchant-center.zip` and to publish automated GitHub releases.

## Repository status

This repository currently contains the GitHub project scaffolding needed to accept the application source from the ZIP archive:

- Continuous integration for repository hygiene checks.
- Release automation for version tags.
- A changelog seeded with the first release entry.

> Note: the ZIP file referenced by the IDE (`/Users/juliankanini/Downloads/agentic-merchant-center.zip`) is not present inside this execution environment. Add or extract the ZIP contents into this repository before merging application-specific code.

## Getting started

1. Extract the ZIP contents into the repository root.
2. Review the resulting files and remove `.gitkeep` if real source files are present.
3. Run the local checks described below.
4. Push the branch and open a pull request.

## Local checks

Run the same basic checks as CI before pushing:

```bash
git status --short
test -f README.md && test -f CHANGELOG.md && test -f .github/workflows/ci.yml && test -f .github/workflows/release.yml
ruby -e 'require "yaml"; Dir[".github/workflows/*.yml"].each { |workflow| YAML.load_file(workflow); puts "validated #{workflow}" }'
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
