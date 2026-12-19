# WebMCP — tools for the browser's AI agent

WebMCP lets a page register tools with an AI agent running in the user's browser (`document.modelContext.registerTool`). The agent calls them inside the user's session, so every request a tool makes goes through the same routes, CSRF, `password.confirm` and server authorization as a click.

The layer wraps Google's `use-webmcp-tool` (pinned, 0.x). That package handles registration, AbortSignal cleanup and result formatting; the wrapper adds the flag, the auth check and CASL gating.

## Runtime prerequisites

- `VITE_WEBMCP_ENABLED=true` in `.env`, then rebuild. Unset or anything else means no tool registers.
- A browser with WebMCP: Chrome 146+ with the WebMCP flag in `chrome://flags`. `installModelContextShim()` in `app.tsx` maps the older `navigator.modelContext` onto `document.modelContext`.
- Inspect registered tools with the Model Context Tool Inspector extension.

## Register a tool — `useAppTool`

Always go through `@/hooks/use-app-tool`, never `useWebMCP` directly. It registers only when the flag is on, a user is signed in, and the CASL ability allows the `permission`.

```tsx
useAppTool<{ search?: string }>({
  annotations: { readOnlyHint: true, untrustedContentHint: true },
  description: "Search the examples list on this page.",
  execute: ({ search }) => fetchRowsSomehow(search),
  inputSchema: { properties: { search: { type: "string" } }, type: "object" },
  name: "examples_search",
  permission: { action: Action.Read, entity: Entity.Examples },
});
```

- `permission` is required. Use `"authenticated"` only for a tool whose output is already permission-filtered (like `app_list_destinations`, built from `useNavItems()`).
- Name tools `<entity>_<verb>` in snake_case. Global tools use the `app_` prefix.
- Keep `inputSchema` a module-level constant. The hook re-registers when the serialized schema changes.
- `execute` may return a string or any JSON value. A thrown error becomes an `isError` result for the agent.

## Where tools live

- **Page-scoped** — call `useAppTool` in the page component. The tool exists only while the page is mounted. `shared/users/index.tsx` is the example: `users_search` and `users_open_create_form`.
- **App-wide** — add to `components/x/webmcp/app-tools.tsx`, mounted once in `AppLayout`.

## Rules for tool behaviour

- **Drive the UI, don't bypass it.** A search tool should change the page's own state (for tables: `router.get` with `only: [propKey]`, which `use-server-table` reads back from the URL). The human then sees what the agent sees.
- **Writes open UI; they never submit.** Set `consequentialHint: true` and prefill the existing form or dialog. The human reviews and saves. Never call a store/update/destroy route from `execute`.
- **Mark user-entered data untrusted.** Any tool returning names, emails, comments or other stored text sets `untrustedContentHint: true` — that text can carry prompt injection.
- **Return small, flat JSON.** Pick the fields the agent needs; never return a whole Inertia prop.
- **Allow-list navigation.** `app_navigate` only accepts URLs from `app_list_destinations`. Copy that pattern for any tool that takes a URL.

Client gating is convenience only. The server must enforce the same permission, as for every other UI action.

## Testing

Mock `document.modelContext` with `{ registerTool: vi.fn() }`, stub `VITE_WEBMCP_ENABLED`, render inside `AbilityProvider`, then call the captured `execute`. See `hooks/__tests__/use-app-tool.test.tsx` and `components/x/webmcp/__tests__/app-tools.test.tsx`.
