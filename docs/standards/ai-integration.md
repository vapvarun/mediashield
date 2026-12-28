# AI integration (MediaShield copy)

Synced from the portfolio standard `~/.claude/workflows/wp-ai-integration.md`, owner decision 2026-12-02.
Change the portfolio file first, then this copy.

## Today

MediaShield and MediaShield Pro make no AI model calls. They are ready for AI through the WordPress
Abilities API: every owner outcome is an executable ability, for administrators only (`includes/REST/Abilities.php` in
Free, one table, one loop; Pro adds its rows through the `mediashield_abilities` filter from
`mediashield-pro/includes/REST/Abilities.php`). An AI agent on the site uses those abilities; the plugin
does not call a model itself.

## Rule for any future AI feature

1. **Core client only.** Every model call goes through one seam in this plugin that calls
   `wp_ai_client_prompt()` behind `wp_supports_ai()`. Provider and key come from Settings > Connectors.
   No provider adapters, no direct provider HTTP calls, no plugin AI key. One optional Model override
   is allowed while WordPress has no model control: a dropdown of the connected provider's models, blank =
   WordPress chooses (owner, 2026-12-03).
2. **Below WordPress 7.0 or no connector:** the feature shows "Needs WordPress 7.0 and an AI provider in
   Settings > Connectors" with a link. Never a fatal, never a blank result.
3. **Only exception:** an operation core cannot do yet (embeddings, speech-to-text) makes one direct call
   that reads the key from the Connectors OpenAI connector, and moves to core once core supports it.
4. **Status and test:** the AI screen shows provider + model, a Test connection button that runs one tiny
   call through the seam and shows the provider error in plain words, and the last failure with its time.
   A failing call is recorded and shown, never swallowed.
5. **Abilities:** an AI feature that acts on site data passes this plugin's abilities to the core client
   with `using_abilities()`. A new member or owner outcome gets its ability row in the same release.

## Abilities rules (apply to every new row)

- Executes through the outcome's REST route, so the route's permission check, validation and
  sanitization run unchanged (`rest_do_request`, in process, not an HTTP call).
- The permission check is the route's own `permission_callback`, called with the same request, so there is
  no second list of capabilities to keep in step.
- The input schema is the route's own arguments plus its path placeholders; input the ability always sends
  (`fixed`, e.g. the bulk route's `action`) is not asked of the caller.
- `annotations` set honestly: anything that deletes, trashes, revokes or removes is `destructive`.
- `wp eval-file wp-content/plugins/mediashield/tests/abilities/test-abilities.php` must end in ALL PASS.
