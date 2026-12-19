import { setupServer } from "msw/node";

// Empty by default, on purpose. A shared handler list turns into a second,
// invisible source of truth about what the API returns; each suite declares the
// responses it depends on with `server.use(...)` instead, next to the assertions
// that rely on them.
export const server = setupServer();
