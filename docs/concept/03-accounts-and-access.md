# Accounts and access

> Concept document, status: **implemented**

## Purpose

NextSearch shows file contents to people who may have no access to the Nextcloud behind it. Who gets in, by which route, and what they may do there is therefore decided in NextSearch alone. The principles and the consequences for daily use are in [permissions.md](../permissions.md).

## Roles and grants

There are administrators and users. A user sees the folders granted to the account, an administrator sees all of them. A grant covers a watched folder with all its subfolders. There is no finer level.

Rules for accounts ([`UserController.php`](../../backend/app/Http/Controllers/Admin/UserController.php)):

- An e-mail address belongs to one account.
- Passwords have at least 12 characters.
- Nobody can disable or delete the account they are signed in with.
- At least one active administrator always remains.

On the first start the administrator from `ADMIN_EMAIL` and `ADMIN_PASSWORD` is created. If the account exists already, its password stays. It only gets the administrator role back if it lost it ([`BootstrapCommand.php`](../../backend/app/Console/Commands/BootstrapCommand.php)).

## Life of an account

### Invitations

An account created without a password gets a link through which the person sets one. NextSearch sends no mail: the link is shown once to whoever created the account, and they pass it on. It works once and is valid for a week by default. A new link replaces the old one.

For an account that already has a password, the link works as a reset. Two-factor stays in force after that. [api.md](../api.md#accounts) has the details.

### Disabling and deleting

A disabled account gets in by no route, and everything belonging to it is kept. Deleting removes the account with its private tags, personal assignments, saved searches and keys. It is only possible in the interface, where the warning is.

## Ways in

| Route | Credential | Reach |
|---|---|---|
| Interface | password, plus a code if two-factor is on | everything the role allows |
| HTTP API | personal key | searching, reading metadata, tags |
| Admin API | personal key with admin flag | accounts, folders, grants, crawls |
| MCP | personal key, or OAuth token | searching and reading metadata, setting tags |

On every route the rights are those of the owner at that moment. If a grant is withdrawn, existing keys and connections lose it as well.

### Signing in

After five wrong passwords for an address from the same source, sign-in pauses for up to five minutes. The second step with the two-factor code has the same limit. Whether an account is disabled is only said once the password was right ([`SessionController.php`](../../backend/app/Http/Controllers/Auth/SessionController.php)).

Two-factor with an authenticator app is optional, and everyone decides for their own account. It takes effect once the first code has been confirmed, so an abandoned setup locks nobody out. Recovery codes work once each. Switching it off requires the password ([`TwoFactorController.php`](../../backend/app/Http/Controllers/Auth/TwoFactorController.php)).

### Personal keys

A key is shown once when it is created and stored only as a hash. It may have an expiry date. Keys are managed in the interface only, a key cannot create another one.

The admin API needs a key on which an administrator has set the admin flag. An ordinary administrator key is not enough. If the owner loses the role, the key stops working there. See [api.md](../api.md#the-key).

### MCP connections

A client such as Claude Desktop fetches its access through a consent page in the interface. Reading always belongs to it, setting tags is a separate switch. Connections are listed in the user settings and can be cut there. [mcp.md](../mcp.md) describes the flow, the lifetimes and the settings.

## What stays in the interface

Neither API nor MCP offers file contents, instance credentials, deletion of accounts or folders, or index maintenance. The reasons are in [api.md](../api.md#what-the-api-deliberately-does-not-do) and [mcp.md](../mcp.md#what-it-deliberately-does-not-do).

## Open questions

None.

## Change log

| Date | Change | Author |
|------|--------|--------|
| 2026-12-17 | Written from code and existing documentation, version 0.10.0 | specumentation |
