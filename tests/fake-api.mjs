// A stand-in for the Automatio API, for tests of plugins in a real content system. No dependencies.
//   node testing/fake-api.mjs [port]      the key is "test-key"
// GET /calls returns what was asked, so a test can check it.
import { createServer } from "node:http";

const port = Number(process.argv[2] ?? 8099);
const calls = [];
const tasks = new Map();

export const ANSWER = `# Heat pumps in short

A heat pump moves heat instead of making it. See [the first source](https://example.com/one).

## How it works

- It takes heat from the air
- It gives **heat** to the house

It works in winter too, and uses less electricity than an electric heater.

## Sources

1. [Example](https://example.com/one)
`;

const HOSTILE = `\n<script>window.automatioInjected = true</script><img src=x onerror="window.automatioInjected = true">\n\n[a](javascript:window.automatioInjected=true)\n`;

const server = createServer(async (request, response) => {
  const chunks = [];
  for await (const chunk of request) chunks.push(chunk);
  const body = chunks.length ? JSON.parse(Buffer.concat(chunks).toString() || "null") : null;
  const path = request.url.replace(/^\/api\/v1/, "");
  const send = (status, data) => {
    response.writeHead(status, { "content-type": "application/json" });
    response.end(JSON.stringify(data));
  };
  if (path === "/calls") return send(200, calls);
  calls.push({ method: request.method, path, body, agent: request.headers["user-agent"] });
  if (request.headers.authorization !== "Bearer test-key") {
    return send(401, { error: "This API key is not valid", remedy: { action: "Make a new key." } });
  }
  if (path === "/me") return send(200, { key: { id: "k", name: "test" }, capabilities: {}, limits: {} });
  if (path === "/agent" && request.method === "POST") {
    const id = tasks.get(body.idempotencyKey)?.id ?? `job-${tasks.size + 1}`;
    if (!tasks.has(body.idempotencyKey)) tasks.set(body.idempotencyKey, { id, looks: 0, hostile: body.goal.includes("[hostile]") });
    return send(202, { jobId: id, conversationId: id, status: "running" });
  }
  const job = path.match(/^\/agent\/(.+)$/);
  if (job) {
    const task = [...tasks.values()].find(({ id }) => id === decodeURIComponent(job[1]));
    if (!task) return send(404, { error: "No such task" });
    task.looks += 1;
    return send(200, task.looks < 2
      ? { jobId: task.id, status: "running", creditsSpent: 3 }
      : { jobId: task.id, status: "completed", result: task.hostile ? ANSWER + HOSTILE : ANSWER, creditsSpent: 36 });
  }
  if (path === "/tools/web_read_url") {
    return send(200, { success: true, data: { url: body.url, title: "Example Domain", content: "# Example Domain\n\nThis page is for examples.", length: 44 } });
  }
  if (path === "/tools/web_search") {
    return send(200, { success: true, data: { results: [{ title: "Example", url: "https://example.com", description: "An example" }], total_results: 1 } });
  }
  return send(404, { error: "Unknown address" });
});
server.listen(port, "0.0.0.0", () => console.log(`Fake Automatio API on http://127.0.0.1:${port}/api/v1`));
