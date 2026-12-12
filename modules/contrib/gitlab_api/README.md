This module integrates to GitLab utilizing the GitLab API version 4.

All API resources are available through simple calls like

```php
$api = \Drupal::service('gitlab_api.api');
$groups = $api->getClient()->groups();
```

to receive a list of all groups on a GitLab instance.

The module supports GitLab server profiles as config entities, so you can create
as many you like and talk to all the GitLab instances that matter to you from
within your Drupal site.

Beware, if you're using this together with Drupal's GitLab instance at
git.drupalcode.org, you may have limited access due to restricted permissions,
see [Allow full access to Gitlab API (subject to user permission
limits)](https://www.drupal.org/project/infrastructure/issues/3379836) for
further details.

This module utilizes the [GitLabPHP Client](https://github.com/GitLabPHP/Client)
and dynamically provides all the methods, that are implemented there, to the
API service of this module.

Full documentation of the GitLab API can be found at
https://docs.gitlab.com/api/api_resources/

With the ECA GitLab API submodule, you can also leverage all API methods from
within [ECA](https://www.drupal.org/project/eca) models.

This module also comes with [webform](https://www.drupal.org/project/webform)
handler plugins which allow you to create a new project or a new issue from a
webform submission.

## Contents

- [GitLab servers and projects](#gitlab-servers-and-projects)
- [Webhooks](#webhooks)
- [ECA integration](#eca-integration)
- [Tool plugins](#tool-plugins)
- [Choosing the project of the Create Issue webform handler](#choosing-the-project-of-the-create-issue-webform-handler)
- [GitLab quick actions](#gitlab-quick-actions)
- [Upgrading](#upgrading)

## GitLab servers and projects

The module separates "where GitLab lives" from "which GitLab project you work
with". Both are config entities, and both are managed under Configuration >
Web services > Gitlab Servers (`/admin/config/services/gitlab-server`). The
page has two tabs, "Servers" and "Projects".

### Servers

A GitLab server has:

- **URL**: the address of the instance without a trailing slash, for example
  `https://gitlab.com`.
- **Authentication token**: a [Key](https://www.drupal.org/project/key) that
  holds a GitLab personal or project access token. Projects use it unless they
  bring their own token.
- **Default server**: the server that API calls use when no server is named.
  Only one server can be the default.
- **Enabled**: a disabled server is never contacted and cannot be selected for
  projects.

### Projects

Add projects on the "Projects" tab. A GitLab project entity has:

- **Machine name**: the Drupal ID of the project. It is part of the webhook
  URL.
- **GitLab Server**: the server the project lives on.
- **GitLab numeric project ID**: the project ID shown by GitLab. It must be
  unique per server, so two servers can use the same number.
- **GitLab project path**: the path with namespace, such as `mygroup/myproject`.
- **Access token source**: either "Inherit from the server's authentication
  token" or "Use a Key entity (per-project override)". The override is useful
  for a project access token with narrower rights.
- **Webhook secret(s)**: one or more Keys. A request is accepted when its
  secret matches any of them, so you can add the new secret before you remove
  the old one when you rotate. Optional when the project requires a signature.
- **Webhook signing tokens**: Keys that hold GitLab signing tokens. A signed
  request must match one of them, see
  [Webhook signing tokens](#webhook-signing-tokens).
- **Require a signature**: rejects every webhook without a valid signature,
  even with a correct secret token.
- **Maintainer usernames**: comma-separated GitLab usernames without `@`. The
  ECA slash command condition uses them to decide who may give commands.
- **Dispatch confidential issue and comment events**: off by default. When
  checked, events of confidential issues, comments on them and internal
  comments are dispatched, see [Events](#events). ECA models may then forward
  confidential content outside GitLab, for example to email, chat or AI
  services. Only check it when every model reacting to these events handles
  confidential content appropriately.
- **Enabled**: a disabled project is ignored.

A project is operational when it is enabled and its server exists and is
enabled. Webhooks, tools and the webform handlers only work with operational
projects.

## Webhooks

GitLab can notify your site about pushes, issues, comments, merge requests and
pipelines. The module receives these notifications and turns them into Drupal
events. ECA models can react to them, and so can your own event subscribers.

### Set up a webhook

1. Create a GitLab project entity in Drupal. Unless it requires a signature,
   select at least one Key for its webhook secret. Note the machine name.
2. In GitLab, open the project and go to Settings > Webhooks.
3. As URL, enter `https://example.com/gitlab-api/webhook/{project}`. Replace
   `{project}` with the machine name of the Drupal GitLab project entity, not
   the GitLab project ID.
4. As secret token, enter the value of one of the Keys you selected. GitLab
   sends it in the `X-Gitlab-Token` header. A signing token can be used
   instead or in addition, see
   [Webhook signing tokens](#webhook-signing-tokens).
5. Select the triggers you need and save the webhook.

### Webhook signing tokens

GitLab can sign every webhook request with a signing token. A valid signature
proves that the request comes from GitLab and that nobody changed it on the
way. This is stronger than the secret token, which GitLab sends as plain text
in the `X-Gitlab-Token` header.

To verify signatures for a GitLab project:

1. In GitLab, generate a signing token for the webhook and copy it. GitLab
   shows it only once. It starts with `whsec_`.
2. In Drupal, create a Key entity that holds this signing token.
3. Edit the GitLab project in Drupal and select the Key under "Webhook signing
   tokens".
4. Optionally, check "Require a signature". The project then rejects every
   webhook without a valid signature, even with a correct secret token. The
   webhook secrets are then optional, and GitLab no longer needs a secret
   token.

When a webhook carries a signature and the project has a signing token, only
the signature counts. An invalid signature is rejected and the secret token is
not checked. A webhook without a signature is checked against the secret
token, unless the project requires a signature.

A project accepts several signing tokens. A webhook passes when its signature
matches any of them. To rotate a token, generate a new one in GitLab and
create a Key for it. Select the new Key next to the old one. Webhooks sent
before the new Key is selected are rejected. Remove the old Key once GitLab
signs with the new token.

The signature covers the `webhook-timestamp` header. The module rejects a
webhook when this timestamp differs from the server clock by more than 300
seconds, in either direction. This prevents replaying old requests, so keep
the server clock in sync.

### Events

The module only reacts to the following values of the `X-Gitlab-Event` header.
Any other event is answered with 200 and ignored.

| GitLab event          | Drupal event                                              |
|-----------------------|-----------------------------------------------------------|
| `Push Hook`           | push                                                      |
| `Tag Push Hook`       | tag push                                                  |
| `Issue Hook`          | issue created, updated, closed or reopened, by its action |
| `Note Hook`           | comment                                                   |
| `Merge Request Hook`  | merge request                                             |
| `Pipeline Hook`       | pipeline                                                  |

For issues, the action `open` creates "issue created", `close` creates "issue
closed" and `reopen` creates "issue reopened". Every other action creates
"issue updated".

GitLab sends confidential issues as `Confidential Issue Hook`. It sends
comments on confidential issues, and internal comments on any issue or merge
request, as `Confidential Note Hook`. When the project has "Dispatch
confidential issue and comment events" checked, these are dispatched like
`Issue Hook` and `Note Hook`. Otherwise, they are answered with 200 and
ignored.

A request whose body is not a JSON object is logged as a warning and answered
with 200. It is not dispatched and not recorded as a processed delivery.

### Repeated deliveries

GitLab can send the same delivery again, for example after a timeout or when
someone uses "Resend Request". The module recognizes a delivery by the first
non-empty header out of `webhook-id`, `Idempotency-Key` and
`X-Gitlab-Event-UUID`. Without any of these, it uses the request body. A
delivery it has already processed is answered with 200 and not dispatched
again.

### Rejected requests

Everything that fails authentication gets the same bare `403 Access denied.`
response. That covers an unknown project, a project that is not operational,
a wrong or missing secret token, an invalid signature and a missing required
signature. The response does not reveal which check failed, so outsiders
cannot probe for project names. The cause is written to the `gitlab_api` log
channel.

Rejected requests are counted per project and client IP address. Unknown
projects, inoperable projects, wrong tokens, invalid signatures and missing
required signatures each count once. After 50 rejected requests within 60
seconds, every further request from that IP for the project gets the 403
until the window passes. Valid deliveries do not count.

### Timing and failing listeners

The module processes an event synchronously, while GitLab waits for the
response. GitLab.com
[cancels a webhook request after 10 seconds](https://docs.gitlab.com/user/gitlab_com/#other-limits).
On a self-managed instance, the administrator
[configures this timeout](https://docs.gitlab.com/administration/instance_limits/#webhook-timeout).
GitLab also
[advises receivers to respond quickly](https://docs.gitlab.com/user/project/integrations/webhooks/#webhook-receiver-requirements).
Keep the ECA models on these events fast. Move slow work, such as calls to
external services, into a queue.

If a listener throws an exception, the module logs the error and forgets the
delivery. It still answers with 200, so a bug on your site cannot make GitLab
disable the webhook. GitLab does not retry on its own after a 200. If the same
delivery arrives again, for example through "Resend Request", the module
processes it again.

## ECA integration

The ECA GitLab API sub-module (`eca_gitlab_api`) needs the
[ECA](https://www.drupal.org/project/eca) module in version 3.1 or later. It
brings events, conditions and actions to your models.

### Events

Each webhook event has its own ECA event in the "GitLab" category:

| ECA event               | Fired by                                    |
|-------------------------|---------------------------------------------|
| GitLab push             | `Push Hook`                                 |
| GitLab tag push         | `Tag Push Hook`                             |
| GitLab issue created    | `Issue Hook` with action `open`             |
| GitLab issue updated    | `Issue Hook` with action `update`, or any action not listed here |
| GitLab issue closed     | `Issue Hook` with action `close`            |
| GitLab issue reopened   | `Issue Hook` with action `reopen`           |
| GitLab comment          | `Note Hook`                                 |
| GitLab merge request    | `Merge Request Hook`                        |
| GitLab pipeline         | `Pipeline Hook`                             |

For projects with "Dispatch confidential issue and comment events" checked,
the issue events also fire for `Confidential Issue Hook`. The comment event
also fires for `Confidential Note Hook`. The token `[event:confidential]` tells
them apart.

Every event can apply to all GitLab projects or only to selected ones.

The events provide these tokens. Tokens that do not apply to an event type
are not set.

| Token                         | Content                                              | Events                       |
|-------------------------------|------------------------------------------------------|------------------------------|
| `[event:project_id]`          | Machine name of the Drupal GitLab project            | all                          |
| `[event:gitlab_project_id]`   | Numeric GitLab project ID                            | all                          |
| `[event:user_username]`       | GitLab username who triggered the event              | all                          |
| `[event:user_id]`             | GitLab user ID who triggered the event               | all                          |
| `[event:maintainer_mentions]` | Maintainers of the project as `@user` mentions       | all                          |
| `[event:payload_json]`        | Full webhook payload as JSON                         | all                          |
| `[event:confidential]`        | TRUE for a confidential issue or comment, else FALSE | all                          |
| `[gitlab_project]`            | The GitLab project entity                            | all                          |
| `[event:ref]`                 | Git ref, a branch or tag                             | push, tag push               |
| `[event:commits_count]`       | Number of commits in the push                        | push, tag push               |
| `[event:issue_iid]`           | Issue number as GitLab shows it                      | issue, comment               |
| `[event:issue_id]`            | Global issue ID                                      | issue, comment               |
| `[event:issue_url]`           | Issue URL                                            | issue, comment               |
| `[event:issue_title]`         | Issue title                                          | issue                        |
| `[event:issue_action]`        | Issue action                                         | issue                        |
| `[event:labels]`              | List of label titles                                 | issue                        |
| `[event:labels_text]`         | Label titles, comma-separated                        | issue                        |
| `[event:body]`                | Issue description or comment text                    | issue, comment               |
| `[event:note_id]`             | Comment ID                                           | comment                      |
| `[event:notable_type]`        | What the comment belongs to, such as `Issue`         | comment                      |
| `[event:notable_id]`          | Global ID of what the comment belongs to             | comment                      |
| `[event:comment_url]`         | Comment URL                                          | comment                      |
| `[event:mr_iid]`              | Merge request number as GitLab shows it              | merge request, pipeline, comment |
| `[event:mr_title]`            | Merge request title                                  | merge request                |
| `[event:mr_action]`           | Merge request action                                 | merge request                |
| `[event:mr_url]`              | Merge request URL                                    | merge request, pipeline      |
| `[event:pipeline_id]`         | Pipeline ID                                          | pipeline                     |
| `[event:pipeline_status]`     | Pipeline status, such as `success` or `failed`       | pipeline                     |

### Conditions

**GitLab: comment matches slash command** checks whether a line of the text
starts with a command such as `/triage`. Configure these options:

- **Comment body**: the text to scan. The default is `[event:body]`.
- **Slash command**: the command name without the slash. Letters, digits, `_`,
  `:` and `-` are allowed.
- **Arguments**: comma-separated names of the positional arguments. A leading
  `*` makes an argument required.
- **Only project maintainers**: on by default. The author must be listed in the
  "Maintainer usernames" of the GitLab project. A project without maintainers
  never matches.
- **Also match edited comments**: off by default. Then only new comments and
  new issues match. Closing, reopening and other issue updates never match.

Lines inside fenced code blocks, multi-line block quotes and HTML blocks are
ignored, just like GitLab does for its own quick actions. When the condition
matches, the tokens `[gitlab_slash:command]` and `[gitlab_slash:arg:name]`
hold the command and its arguments.

**GitLab: body follows template** checks the structure of a text. Each check
is optional, and the condition passes when every check you set passes:

- **Body**: the text to check. The default is `[event:body]`.
- **Minimum character count**: the shortest allowed text.
- **Minimum heading count**: the number of Markdown headings the text needs.
- **Required headings**: one heading title per line. Each title must appear as
  a heading of any level. The comparison ignores case.

### Actions

The module also provides one ECA action for every method of the GitLab API
client, listed as "Class name: method name". Each action has these settings:

- **GitLab Instance**: the GitLab server to call. You can select a server, or
  choose the token option to supply the server machine name from a token.
- **Arguments** of the API method. Text fields accept tokens, and array
  arguments are written as YAML.
- **Name of token**: the token that receives the result of the API call.

These actions use the authentication token of the selected server. If the
call fails, the action fails and the error is logged to the `gitlab_api`
channel.

## Tool plugins

If the [Tool](https://www.drupal.org/project/tool) module is installed, the
module provides these tools. AI agents and other tool consumers can use them to
work with GitLab issues and merge requests.

| Tool ID                            | Label                                      |
|------------------------------------|--------------------------------------------|
| `gitlab_api_add_issue_comment`     | GitLab: add comment to issue               |
| `gitlab_api_add_issue_label`       | GitLab: add label(s) to issue              |
| `gitlab_api_add_mr_comment`        | GitLab: add comment to merge request       |
| `gitlab_api_change_issue_title`    | GitLab: change issue title                 |
| `gitlab_api_close_issue`           | GitLab: close issue                        |
| `gitlab_api_open_issue`            | GitLab: reopen issue                       |
| `gitlab_api_remove_issue_label`    | GitLab: remove label(s) from issue         |
| `gitlab_api_set_issue_assignee`    | GitLab: set issue assignee                 |
| `gitlab_api_set_issue_state`       | GitLab: set issue state                    |
| `gitlab_api_set_issue_weight`      | GitLab: set issue weight                   |
| `gitlab_api_unset_issue_assignee`  | GitLab: unassign user from issue           |
| `gitlab_api_update_issue_body`     | GitLab: update issue body                  |

Every tool takes the machine name of a GitLab project entity as input and
sends its request with that project's access token. The tool fails for a
project that is not operational.

- **Permission**: users need "Use GitLab API tools". It is marked as
  restricted, because a tool can do whatever the project's token can do. Grant
  it only to trusted users and AI agents.
- **Destructive tools**: only the tools that add data are not destructive:
  "GitLab: add comment to issue", "GitLab: add comment to merge request" and
  "GitLab: add label(s) to issue". All other tools change or remove data and
  are flagged as destructive. The Tool module reports the flag, for example in
  `drush tool:info`. Callers that confirm destructive tools may ask before
  running them.
- **Quick actions**: text sent to GitLab by the comment and body tools is
  neutralized by default. See [GitLab quick actions](#gitlab-quick-actions).

## Choosing the project of the Create Issue webform handler

The Create Issue handler only creates issues in GitLab projects configured in
Drupal (GitLab Projects config entities). The project determines the GitLab
server and the access token used. Its "GitLab project source" setting offers
two modes:

- **A configured project selected here**: pick one enabled project from the
  list. Options show the project label, its GitLab path and its server, so
  projects with the same path on different servers can be told apart.
- **A configured project selected by a token for each submission**: enter a
  token, such as `[webform_submission:values:project]`, that resolves to the
  machine name of a configured project. A select element whose option values
  are project machine names is the usual source. Numeric GitLab project IDs,
  project paths and any other value are rejected.

In token mode, the "Allowed GitLab projects" checkboxes form the allowlist of
projects the token may select. At least one project must be checked; the
handler cannot be saved otherwise. Projects configured later are not allowed
until they are checked here. Check only the projects the submitter may reach,
especially when the token comes from data the submitter controls.

Before any GitLab request, the handler checks that the selected project
exists, is enabled, is on an enabled server and, in token mode, is on the
allowlist. An empty allowlist, for example in imported configuration, allows
no project. This check runs on the server for every submission, so altered
form input or direct requests cannot bypass it. A rejected submission is saved
without an issue, the reason is logged to the `gitlab_api` channel and the
submitter sees a generic error message.

## GitLab quick actions

GitLab runs a quick action such as `/close`, `/assign @user` or `/merge` when
a line of an issue description or comment starts with `/`, also when the text
is written through the API. The action runs with the rights of the GitLab
access token the module uses. To keep text from submitters, webhooks or AI
agents from running quick actions, the module puts one space before every line
that starts with `/`. GitLab then shows the line as text. Rendered Markdown
looks the same; only inside code blocks the extra space is visible.

- **Tools**: "GitLab: add comment to issue", "GitLab: add comment to merge
  request" and "GitLab: update issue body" neutralize their body by default.
  Set their "Allow quick actions" input (`allow_quick_actions`) only when the
  body cannot contain text from untrusted sources, for example a fixed text in
  an ECA model.
- **Create Issue webform handler**: only the token values in the issue
  description are neutralized. Quick actions written into the description
  template itself, such as `/label ~support` on a line of its own, keep
  working. Submission values are neutralized even when their token uses a
  decoding suffix such as `:htmldecode` or `:striptags`. Titles need no
  protection, because GitLab ignores quick actions in titles.
- **ECA GitLab API actions**: these generic actions send text to GitLab as
  given. Whoever builds the ECA model is responsible for neutralizing text
  from untrusted sources before passing it on.

## Upgrading

Sites that come from 2.x or 3.0.0-alpha1 find the upgrade steps and the
changes of 3.0 in [UPGRADE.txt](UPGRADE.txt).
