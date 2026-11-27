const assert = require("node:assert/strict");
const { spawn, spawnSync } = require("node:child_process");
const { createServer } = require("node:http");
const path = require("node:path");

const base = "http://127.0.0.1:33364";
const debug = "http://127.0.0.1:33365";
const requests = [];
const procedure = (id, name) => ({ id, name, default_price_mxn: 100 });
const api = createServer(async (req, res) => {
  const url = new URL(req.url, base);
  const send = (data, status = 200) => {
    res.writeHead(status, { "Content-Type": "application/json" });
    res.end(JSON.stringify(data));
  };
  switch (url.pathname) {
    case "/api/auth/me":
      return send({ data: { id: "admin", role: "clinic_admin", name: "Administración",
        permissions: ["clinical.view", "clinical.write", "inventory.view", "inventory.manage"] } });
    case "/api/tenant/info":
      return send({ data: { id: "clinic", name: "Prueba lote", settings: {} } });
    case "/api/procedures":
      return send({ data: [procedure("proc-1", "Endodoncia"), procedure("proc-2", "Limpieza")] });
    case "/api/users/dentists":
      return send({ data: [{ id: "dentist-test", name: "Dentista" }] });
    case "/api/inventory-items":
      return send({ data: [{ id: "material-test", name: "Guantes", unit: "pieza", stock_quantity: 0, consumable: true }] });
    case "/api/treatments/batch": {
      let input = "";
      for await (const chunk of req) input += chunk;
      const body = JSON.parse(input);
      requests.push(body);
      if (requests.length === 1) {
        return send({ message: "Stock insuficiente de Guantes", errors: { inventory_shortage: ["Stock insuficiente de Guantes. Disponible: 0 pieza."] } }, 422);
      }
      if (requests.length === 2) return send({ message: "Sin respuesta" }, 502);
      return send({ data: { clinical_note_id: "note-test", treatments: body.items.map((item) => ({
        client_id: item.client_id, id: item.client_id, clinical_note_id: "note-test",
      })) } }, 201);
    }
    default:
      return send({ data: [] });
  }
});
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
async function until(fn, label, timeout = 40000) {
  const deadline = Date.now() + timeout;
  while (Date.now() < deadline) {
    const result = await fn();
    if (result) return result;
    await sleep(250);
  }
  throw new Error("Tiempo de espera: " + label);
}
async function run() {
  await new Promise((resolve) => api.listen(33363, "127.0.0.1", resolve));
  const next = spawn(process.execPath, ["node_modules/next/dist/bin/next", "dev", "--webpack", "-H", "127.0.0.1", "-p", "33364"], {
    cwd: path.resolve(__dirname, "../../../web"), windowsHide: true, stdio: "inherit",
    env: { ...process.env, NEXT_PUBLIC_API_URL: "http://127.0.0.1:33363", NEXT_PUBLIC_TENANT: "clinic-test",
      NEXT_TELEMETRY_DISABLED: "1", NEXT_FONT_GOOGLE_MOCKED_RESPONSES: path.join(__dirname, "t05-fonts.cjs") },
  });
  const chrome = spawn("C:/Program Files/Google/Chrome/Application/chrome.exe", [
    "--headless=new", "--disable-gpu", "--no-first-run", "--remote-debugging-port=33365",
    "--user-data-dir=" + path.join(__dirname, "t05-chrome"), "--window-size=1300,950", "about:blank",
  ], { windowsHide: true, stdio: "ignore" });
  let ws;
  let js;
  try {
    const page = await until(() => fetch(debug + "/json/list").then((r) => r.json())
      .then((pages) => pages.find((item) => item.type === "page"), () => false), "Chrome");
    await until(() => fetch(base + "/api/ready").then(() => true, () => false), "Next", 65000);
    ws = new WebSocket(page.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
      ws.addEventListener("open", resolve, { once: true });
      ws.addEventListener("error", reject, { once: true });
    });
    let id = 0;
    function cdp(method, params = {}) {
      const request = ++id;
      return new Promise((resolve, reject) => {
        const listener = ({ data }) => {
          const message = JSON.parse(data);
          if (message.id !== request) return;
          ws.removeEventListener("message", listener);
          if (message.error) reject(new Error(JSON.stringify(message.error)));
          else resolve(message.result);
        };
        ws.addEventListener("message", listener);
        ws.send(JSON.stringify({ id: request, method, params }));
      });
    }
    js = async (expression) => (await cdp("Runtime.evaluate", { expression, returnByValue: true })).result.value;
    const click = async (label, partial = false) => until(() => js(`(() => {
      const text = ${JSON.stringify(label)};
      const button = [...document.querySelectorAll('button,[role=option]')].find((el) =>
        (${partial} ? el.textContent.trim().startsWith(text) : el.textContent.trim() === text)
        && !el.disabled && el.getClientRects().length);
      if (!button) return false;
      button.click();
      return true;
    })()`), label);
    await cdp("Network.enable");
    await cdp("Network.setCookie", { name: "sgd_token", value: "stub", url: base, httpOnly: true });
    await cdp("Page.navigate", { url: base + "/t05-ui-check" });
    await click("Endodoncia", true);
    await click("Agregar material…");
    await click("Guantes");
    await click("Agregar a la lista");
    await click("Limpieza", true);
    await click("Agregar a la lista");
    await click("Registrar todo (2)");
    await until(() => js("document.querySelector('[role=alert]')?.textContent.includes('Stock insuficiente de Guantes')"), "error de stock");
    assert.match(await js("document.querySelector('[role=dialog]').innerText"), /Procedimientos seleccionados \(2\)/);
    const initial = requests[0];
    assert.equal(initial.items.length, 2);
    assert.deepEqual(initial.items[0].consumptions[0], { inventory_item_id: "material-test", quantity: 1, unit: "pieza" });
    assert.equal(initial.appointment_id, "visit-test");
    await js("document.getElementById('inventory-shortage-reason').focus()");
    await cdp("Input.insertText", { text: "Procedimiento ya realizado" });
    await click("Registrar procedimientos y reportar faltante");
    await click("Reintentar el lote");
    await until(() => js("Array.from(document.links).some(link => link.href.includes('nota=note-test') && link.textContent.includes('Continuar nota clínica'))"), "enlace de nota");
    assert.equal(requests.length, 3);
    assert.notEqual(requests[1].operation_id, initial.operation_id);
    assert.equal(requests[1].inventory_shortage_reason, "Procedimiento ya realizado");
    assert.deepEqual(requests[1], requests[2]);
    assert.equal(await js("document.querySelector('[role=dialog]').innerText.includes('Procedimientos seleccionados')"), false);
    console.log("Chromium: lote de dos filas, materiales, faltante, motivo, reintento idéntico y enlace de nota verificados.");
  } catch (error) {
    if (js) console.error(await js("document.body?.innerText"));
    throw error;
  } finally {
    ws?.close();
    for (const process of [next, chrome]) {
      if (process.pid) spawnSync("taskkill.exe", ["/PID", String(process.pid), "/T", "/F"], { windowsHide: true });
    }
    api.close();
  }
}
run().catch((error) => { console.error(error); process.exitCode = 1; });
