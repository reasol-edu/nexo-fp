// Pruebas de navegador (Playwright) del JavaScript que PHPUnit no cubre y auditoría de accesibilidad
// con axe-core. Se lanza con scripts/e2e/run.sh, que reutiliza el entorno aislado de las capturas
// (SQLite temporal + fixtures + servidor) y exporta BASE y PW_DIR.
//
//   node scripts/e2e/e2e.mjs [--only=<texto>] [--shard=<n>/<total>]
//
// Cada prueba es una entrada de TESTS con su nombre y una función que recibe `page`. Una prueba falla si
// lanza una excepción. La auditoría de accesibilidad (grupo «a11y») falla con violaciones graves o críticas
// y solo avisa de las moderadas y leves. Se usa el usuario `admin` sobre «IES Ada Lovelace».
import { pathToFileURL } from 'node:url';
import { join } from 'node:path';
import { readFileSync } from 'node:fs';
import { createHmac } from 'node:crypto';

const BASE = process.env.BASE || 'http://127.0.0.1:8124';
const PW_DIR = process.env.PW_DIR;
const PW = PW_DIR
  ? await import(pathToFileURL(join(PW_DIR, 'node_modules/playwright/index.mjs')).href)
  : await import('playwright');
const { chromium } = PW.default ?? PW;
const AXE = PW_DIR ? readFileSync(join(PW_DIR, 'node_modules/axe-core/axe.min.js'), 'utf8') : '';

const CENTRE = 'Ada Lovelace';
const DAW_STAY = 'FFEOE DAW (en curso)';
const only = (process.argv.find((a) => a.startsWith('--only=')) ?? '').slice(7);
// --shard=2/3: solo la segunda de cada tres comprobaciones, para repartirlas entre varias copias del proyecto (cada una con su PORT).
const [shard, shards] = ((process.argv.find((a) => a.startsWith('--shard=')) ?? '').slice(8) || '1/1').split('/').map(Number);

function assert(condition, message) {
  if (!condition) throw new Error(message);
}

const visible = (page, selector) => page.locator(selector).first().isVisible();

/** Abre el detalle de la estancia cuyo nombre contiene `text`. */
async function openStay(page, text) {
  await page.goto(`${BASE}/estancias`, { waitUntil: 'networkidle' });
  const href = await page.evaluate((t) => {
    const size = (x) => x.closest('article, li, div.rounded-2xl').textContent.length;
    const a = [...document.querySelectorAll('a[href^="/estancias/0"]:not([href*="?"])')]   // sin los enlaces con filtro
      .filter((x) => x.closest('article, li, div.rounded-2xl')?.textContent.includes(t))
      .sort((p, q) => size(p) - size(q))[0];   // el contenedor más pequeño: la propia tarjeta de la estancia
    return a?.getAttribute('href');
  }, text);
  assert(href, `no hay estancia «${text}»`);
  await page.goto(`${BASE}${href}`, { waitUntil: 'networkidle' });
  return href;
}

/** Abre la ficha de la primera empresa del listado. */
async function openCompany(page) {
  await page.goto(`${BASE}/empresas`, { waitUntil: 'networkidle' });
  await page.goto(`${BASE}${await page.locator('a[href^="/empresas/0"]').first().getAttribute('href')}`, { waitUntil: 'networkidle' });
}

/** Elige el centro de las pruebas en el selector de centro. */
async function selectCentre(page) {
  await page.goto(`${BASE}/centro`, { waitUntil: 'networkidle' });
  await page.locator(`button:has-text("${CENTRE}")`).first().click();
  await page.waitForLoadState('networkidle');
}

/** Pulsa el botón de un formulario y espera a que se cargue la página a la que lleva; falla si el servidor lo rechaza. */
async function submitWith(page, button) {
  const [response] = await Promise.all([
    page.waitForResponse((r) => r.request().method() === 'POST' && r.request().isNavigationRequest()),
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    button.click(),
  ]);
  assert(response.status() < 400, `el servidor responde ${response.status()} a ${response.url()}`);
}

/** Escribe el usuario y la contraseña de `admin` en la pantalla de inicio de sesión. */
async function signIn(page) {
  await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
  await page.fill('input[name="_username"]', 'admin');
  await page.fill('input[name="_password"]', 'admin');
  await page.click('button[type="submit"]');
  await page.waitForLoadState('networkidle');
}

/** El código de seis cifras (RFC 6238) que mostraría ahora el móvil. */
function totp(secret) {
  const bits = [...secret].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const mac = createHmac('sha1', key).update(counter).digest();
  return String((mac.readUInt32BE(mac[19] & 15) & 0x7fffffff) % 1e6).padStart(6, '0');
}

// ── Pruebas ─────────────────────────────────────────────────────────────────
const TESTS = [
  {
    name: 'selección masiva: casillas, cabecera y barra de acciones',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      const rows = page.locator('[data-bulk-select-target="row"]');
      const total = await rows.count();
      assert(total >= 2, `se esperaban varias casillas de puesto y hay ${total}`);
      assert(!(await visible(page, '[data-bulk-select-target="bar"]')), 'la barra debería estar oculta sin selección');

      await rows.nth(0).check();
      assert(await visible(page, '[data-bulk-select-target="bar"]'), 'la barra debería aparecer al marcar un puesto');
      assert((await page.locator('[data-bulk-select-target="count"]').first().innerText()).includes('1'), 'el contador debería indicar 1');

      await page.locator('[data-bulk-select-target="all"]').first().check();
      const checked = await page.locator('[data-bulk-select-target="row"]:checked').count();
      assert(checked === total, `la casilla de cabecera debería marcarlas todas (${checked}/${total})`);

      await page.locator('[data-action="bulk-select#clear"]').first().click();
      assert(!(await visible(page, '[data-bulk-select-target="bar"]')), 'la barra debería ocultarse al limpiar');
      assert((await page.locator('[data-bulk-select-target="row"]:checked').count()) === 0, 'no debería quedar nada marcado');
    },
  },
  {
    name: 'acción masiva en vivo y deshacer',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      const row = page.locator('[data-bulk-select-target="row"]').first();
      const before = await page.locator('.js-student-row').count();
      await row.check();
      await page.locator('[data-action="bulk-select#run"][data-op="sign"]').first().click();
      // El aviso (toast) aparece tras el re-pintado del componente.
      await page.waitForSelector('text=/puestos? actualizados?|omitidos?/i', { timeout: 8000 });
      assert((await page.locator('.js-student-row').count()) === before, 'el listado debería seguir con las mismas filas');
      const undo = page.locator('[data-live-action-param="restoreBulk"]');
      if (await undo.count()) {
        await undo.first().click();
        await page.waitForSelector('text=/devueltos? a su situación anterior/i', { timeout: 8000 });
      }
    },
  },
  {
    name: 'filtros rápidos: marcar, filtrar y quitar',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      const chips = page.locator('.js-filter-chip:not(.hidden)');
      assert((await chips.count()) > 0, 'debería haber algún filtro rápido con filas');
      const rowsBefore = await page.locator('tbody tr.js-student-row:visible').count();
      const chip = chips.first();
      await chip.click();
      assert((await chip.getAttribute('aria-pressed')) === 'true', 'el filtro debería quedar marcado (aria-pressed)');
      const rowsAfter = await page.locator('tbody tr.js-student-row:visible').count();
      assert(rowsAfter <= rowsBefore, `filtrar no debería mostrar más filas (${rowsBefore} → ${rowsAfter})`);
      await page.locator('.js-filter-clear:visible').first().click();
      assert((await page.locator('tbody tr.js-student-row:visible').count()) === rowsBefore, 'al quitar el filtro vuelven todas las filas');
    },
  },
  {
    name: 'el filtro de la URL (?filtro=) se aplica al entrar',
    run: async (page) => {
      const href = await openStay(page, DAW_STAY);
      await page.goto(`${BASE}${href}?filtro=sin-firmar`, { waitUntil: 'networkidle' });
      const pressed = await page.locator('.js-filter-chip[data-filter="sin-firmar"]').getAttribute('aria-pressed');
      assert(pressed === 'true', 'el filtro «sin-firmar» debería estar activo');
    },
  },
  {
    name: 'búsqueda y filtro de grupo: reducen la lista, avisan si no hay coincidencias y se quitan',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      const rowsBefore = await page.locator('tbody tr.js-student-row:visible').count();
      const search = page.locator('.js-stay-search');
      await search.fill('indra');
      const found = await page.locator('tbody tr.js-student-row:visible').count();
      assert(found > 0 && found < rowsBefore, `buscar por empresa debería dejar algunas filas (${rowsBefore} → ${found})`);
      for (const text of await page.locator('tbody tr.js-student-row:visible').evaluateAll((rows) => rows.map((r) => r.dataset.search.toLowerCase()))) {
        assert(text.includes('indra'), `todas las filas visibles deberían coincidir con la búsqueda (${text})`);
      }
      await search.fill('zzzz sin coincidencias');
      assert(await page.locator('.js-empty-row').isVisible(), 'debería avisar de que no hay coincidencias');
      await search.fill('');
      assert((await page.locator('tbody tr.js-student-row:visible').count()) === rowsBefore, 'al vaciar la búsqueda vuelven todas las filas');
      assert(!(await page.locator('.js-empty-row').isVisible()), 'el aviso de sin coincidencias debería desaparecer');

      // El texto buscado no va a la URL (los nombres de estudiantes no deben acabar en el historial); el grupo sí.
      await search.fill('indra');
      assert(!page.url().includes('indra'), 'la búsqueda de texto no debería escribirse en la URL');
      await search.fill('');
      const group = page.locator('.js-stay-group');
      const options = await group.locator('option').evaluateAll((os) => os.map((o) => o.value).filter(Boolean));
      assert(options.length > 1, 'debería haber varios grupos para filtrar');
      await group.selectOption(options[0]);
      assert(page.url().includes('grupo=' + options[0]), 'el grupo elegido debería quedar en la URL');
      const inGroup = await page.locator('tbody tr.js-student-row:visible').count();
      assert(inGroup > 0 && inGroup < rowsBefore, `el filtro de grupo debería reducir la lista (${rowsBefore} → ${inGroup})`);
      await group.selectOption('');
      assert((await page.locator('tbody tr.js-student-row:visible').count()) === rowsBefore, 'al quitar el grupo vuelven todas las filas');
    },
  },
  {
    name: 'grupos plegables: se oculta el grupo, se recuerda al recargar y la selección múltiple solo cuenta lo visible',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      await page.evaluate(() => Object.keys(window.localStorage).filter((k) => k.startsWith('nexo.stay.collapsed')).forEach((k) => window.localStorage.removeItem(k)));
      await page.reload({ waitUntil: 'networkidle' });
      const rowsBefore = await page.locator('tbody tr.js-student-row:visible').count();
      const toggle = page.locator('tr.table-group-header .js-group-toggle').first();
      assert((await toggle.getAttribute('aria-expanded')) === 'true', 'el grupo debería empezar desplegado');
      await toggle.click();
      assert((await toggle.getAttribute('aria-expanded')) === 'false', 'el grupo debería quedar plegado (aria-expanded)');
      const rowsAfter = await page.locator('tbody tr.js-student-row:visible').count();
      assert(rowsAfter < rowsBefore, `plegar debería ocultar filas (${rowsBefore} → ${rowsAfter})`);

      // «Marcar todos» no marca lo que está oculto por un grupo plegado
      const all = page.locator('[data-bulk-select-target="all"]');
      if (await all.count()) {
        await all.check();
        const checkedHidden = await page.locator('tr.js-student-row.hidden [data-bulk-select-target="row"]:checked').count();
        assert(checkedHidden === 0, 'no debería marcarse ninguna casilla de una fila oculta');
        await all.uncheck();
      }

      await page.reload({ waitUntil: 'networkidle' });
      assert((await page.locator('tbody tr.js-student-row:visible').count()) === rowsAfter, 'el grupo plegado debería recordarse al recargar');
      await page.locator('tr.table-group-header .js-group-toggle').first().click();
      assert((await page.locator('tbody tr.js-student-row:visible').count()) === rowsBefore, 'al desplegar vuelven todas las filas');
    },
  },
  {
    name: 'nueva estancia: niveles agrupados por enseñanza y «Toda la enseñanza» marca los de un grupo',
    run: async (page) => {
      await page.goto(`${BASE}/estancias/nueva`, { waitUntil: 'networkidle' });
      assert(await page.locator('#programme_year_ids').count() === 1, 'debería haber un selector de niveles');
      const groups = await page.evaluate(() => {
        const el = document.getElementById('programme_year_ids');
        return Array.from(el.querySelectorAll('optgroup')).map((og) => ({ label: og.label, levels: og.querySelectorAll('option').length }));
      });
      assert(groups.length > 1, 'los niveles deberían ir agrupados por enseñanza');
      assert(groups.every((g) => g.levels >= 1), 'cada enseñanza ofrece sus niveles');

      // Abre el desplegable y pulsa «Toda la enseñanza» del primer grupo con varios niveles
      const target = groups.findIndex((g) => g.levels > 1);
      assert(target >= 0, 'alguna enseñanza debería tener más de un nivel');
      await page.locator('.ts-wrapper').first().click();
      const button = page.locator(`.ts-dropdown [data-select-group="${target}"]`);
      await button.waitFor({ state: 'visible', timeout: 3000 });
      await button.click();
      const chosen = await page.evaluate(() => document.getElementById('programme_year_ids').tomselect.items.length);
      assert(chosen === groups[target].levels, `«Toda la enseñanza» debería marcar sus ${groups[target].levels} niveles (marcados: ${chosen})`);
    },
  },
  {
    name: 'menú «⋯» del estado: se abre, ofrece volver a borrador y Escape lo cierra',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      const button = page.locator('button[popovertarget^="state-menu-"]').first();
      await button.scrollIntoViewIfNeeded();
      await button.click();
      const menu = page.locator('.js-state-menu:popover-open');
      await menu.waitFor({ state: 'visible', timeout: 3000 });
      assert((await menu.innerText()).match(/borrador/i), 'el menú debería ofrecer volver a borrador');
      const box = await menu.boundingBox();
      const view = page.viewportSize();
      assert(box && box.x >= 0 && box.y >= 0 && box.x + box.width <= view.width && box.y + box.height <= view.height, 'el menú debería quedar dentro de la ventana');
      await page.keyboard.press('Escape');
      assert((await page.locator('.js-state-menu:popover-open').count()) === 0, 'Escape debería cerrar el menú');
    },
  },
  {
    name: 'la barra de búsqueda y la cabecera de la tabla se quedan fijas al hacer scroll (escritorio)',
    run: async (page) => {
      await page.setViewportSize({ width: 1280, height: 800 });
      await openStay(page, DAW_STAY);
      await page.mouse.move(700, 400);
      await page.mouse.wheel(0, 600);
      await page.waitForTimeout(400);
      const bar = await page.locator('.js-stay-toolbar').boundingBox();
      const head = await page.locator('table.table-sticky thead th').first().boundingBox();
      assert(bar && bar.y >= 50 && bar.y < 120, `la barra debería quedar fija bajo la cabecera (y=${bar?.y})`);
      assert(head && head.y >= bar.y + bar.height - 2 && head.y < bar.y + bar.height + 30, `la cabecera de la tabla debería quedar pegada bajo la barra (y=${head?.y})`);
    },
  },
  {
    name: 'duplicar un puesto pregunta cuántas copias',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      const trigger = page.locator('form[data-confirm-copies] .js-confirm-trigger').first();
      if (!(await trigger.count())) return; // sin puestos libres no hay botón
      await trigger.click();
      const overlay = page.locator('.js-confirm-overlay');
      await overlay.waitFor({ timeout: 5000 });
      assert((await overlay.locator('input[type="number"]').count()) === 1, 'el diálogo debería pedir el número de copias');
      await page.keyboard.press('Escape');
      assert((await page.locator('.js-confirm-overlay').count()) === 0, 'Escape debería cerrar el diálogo');
    },
  },
  {
    name: 'ficha del estudiante: diálogo con selectores Sí/No y aviso propio al asignar a quien no tiene NUSS',
    run: async (page) => {
      await openStay(page, DAW_STAY);
      // Un estudiante sin puesto al que se puede asignar uno.
      const row = page.locator('tr.js-student-row:has(.js-assign-trigger):has(a[data-controller="student-profile"])').first();
      if (!(await row.count())) return; // sin alumnado asignable
      await row.locator('a[data-controller="student-profile"]').click();
      const dialog = page.locator('dialog[open]');
      await dialog.waitFor({ timeout: 5000 });
      assert((await dialog.locator('input[type="radio"][name="has_nuss"]').count()) === 2, 'NUSS debería ser un selector doble Sí / No');
      await page.keyboard.press('Escape');
      assert((await page.locator('dialog[open]').count()) === 0, 'Escape debería cerrar la ficha');

      // Se marca sin NUSS desde la propia ficha y se intenta asignar un puesto.
      await row.locator('a[data-controller="student-profile"]').click();
      await dialog.waitFor({ timeout: 5000 });
      await dialog.locator('label:has(input[name="has_nuss"][value="0"])').click();
      await Promise.all([page.waitForLoadState('networkidle'), dialog.locator('button[type="submit"]').click()]);
      await page.waitForSelector('[data-nuss-warning]', { timeout: 10000 });

      const form = page.locator('form.js-assign-form[data-nuss-warning]').first();
      await form.locator('.js-assign-trigger').click();
      await page.locator('.ts-dropdown .option:not(:empty)').nth(1).click();
      const overlay = page.locator('.js-confirm-overlay');
      await overlay.waitFor({ timeout: 5000 });
      assert((await overlay.textContent()).includes('no dispone de NUSS'), 'el aviso debería hablar del NUSS');
      await overlay.locator('.js-confirm-cancel').click();
      assert((await page.locator('.js-confirm-overlay').count()) === 0, 'Cancelar debería cerrar el aviso');
      assert((await page.locator('form.js-assign-form[data-nuss-warning]').count()) > 0, 'cancelar no asigna el puesto');
    },
  },
  {
    name: 'paleta de búsqueda (Ctrl+K): acciones al abrir, búsqueda y Escape',
    run: async (page) => {
      await page.goto(`${BASE}/`, { waitUntil: 'networkidle' });
      await page.keyboard.press('Control+k');
      const input = page.locator('[data-command-palette-target="input"]');
      await input.waitFor({ state: 'visible', timeout: 5000 });
      await page.waitForSelector('[data-command-palette-target="results"] a[data-item]', { timeout: 5000 });
      assert((await page.locator('[data-command-palette-target="results"] a[data-item]').count()) > 0, 'sin escribir deberían verse acciones rápidas');
      await input.fill('Ada');
      await page.waitForTimeout(600);
      await page.keyboard.press('Escape');
      await page.waitForSelector('[data-command-palette-target="dialog"].hidden', { state: 'attached', timeout: 5000 });
    },
  },
  {
    name: 'reparto por docente: las horas se guardan y el total de cada grupo cuadra con sus estudiantes',
    run: async (page) => {
      const href = await openStay(page, 'compartida');
      const section = page.locator('#stay-teachers');
      await section.waitFor({ state: 'visible', timeout: 5000 });

      /** Por grupo: estudiantes y suma de lo que debería tener cada docente. */
      const totals = () => section.evaluate((s) => [...s.querySelectorAll('h3')].map((h) => {
        const block = h.closest('div.px-6');
        const students = parseInt(block.textContent.match(/(\d+)\s+estudiantes?/)[1], 10);
        const expected = [...block.querySelectorAll('tbody tr')].reduce((sum, tr) => sum + parseInt(tr.children[2].textContent, 10), 0);
        return { group: h.textContent.trim(), students, expected };
      }));

      const before = await totals();
      assert(before.length >= 1, 'debería haber al menos un grupo con estudiantes');
      for (const g of before) assert(g.expected === g.students, `${g.group}: reparto ${g.expected} ≠ ${g.students} estudiantes`);

      const input = section.locator('.js-teacher-hours').first();
      const previous = await input.inputValue();
      await input.fill(previous === '77' ? '78' : '77');
      await input.press('Tab');                        // el cambio se guarda al salir del campo
      await page.waitForTimeout(1500);

      const after = await totals();
      for (const g of after) assert(g.expected === g.students, `tras cambiar las horas, ${g.group}: reparto ${g.expected} ≠ ${g.students} estudiantes`);

      await page.goto(`${BASE}${href}`, { waitUntil: 'networkidle' });
      const saved = await page.locator('#stay-teachers .js-teacher-hours').first().inputValue();
      assert(saved === (previous === '77' ? '78' : '77'), `las horas no se han guardado (${saved})`);
    },
  },
  {
    name: 'desplegables de TomSelect: no los recorta su contenedor (todas las pantallas)',
    run: async (page) => {
      const cid = await centreId(page);
      const screens = [
        ['grupos de un docente', async () => {
          await page.goto(`${BASE}/admin/centros/${cid}/docentes-curso`, { waitUntil: 'networkidle' });
          await page.goto(`${BASE}${await page.locator('a[href$="/editar"]').first().getAttribute('href')}`, { waitUntil: 'networkidle' });
        }],
        ['editar centro (administración)', () => page.goto(`${BASE}/admin/centros/${cid}`, { waitUntil: 'networkidle' })],
        ['oferta formativa', () => page.goto(`${BASE}/admin/centros/${cid}/familias`, { waitUntil: 'networkidle' })],
        ['registro de actividad', () => page.goto(`${BASE}/admin/registro-actividad`, { waitUntil: 'networkidle' })],
        ['listado de estancias', () => page.goto(`${BASE}/estancias`, { waitUntil: 'networkidle' })],
        ['nueva estancia', () => page.goto(`${BASE}/estancias/nueva`, { waitUntil: 'networkidle' })],
        ['nuevo puesto', async () => { const h = await openStay(page, DAW_STAY); await page.goto(`${BASE}${h}/nuevo-puesto`, { waitUntil: 'networkidle' }); }],
        ['editar puesto', async () => {
          await openStay(page, DAW_STAY);
          // Los puestos registrados están bloqueados: se busca el primero cuyo formulario sea editable.
          const hrefs = await page.locator('a[href*="/puesto/"][href$="/editar"]').evaluateAll((as) => as.map((a) => a.getAttribute('href')));
          for (const href of hrefs.slice(0, 8)) {
            await page.goto(`${BASE}${href}`, { waitUntil: 'networkidle' });
            if (await page.locator('.ts-wrapper:not(.disabled):not(.locked)').count()) break;
          }
        }],
        ['editar empresa', async () => {
          await page.goto(`${BASE}/empresas`, { waitUntil: 'networkidle' });
          await page.goto(`${BASE}${await page.locator('a[href^="/empresas/0"]').first().getAttribute('href')}`, { waitUntil: 'networkidle' });
        }],
      ];

      let checked = 0;
      const problems = [];
      const skipped = [];
      for (const [label, go] of screens) {
        await go();
        const total = await page.locator('.ts-wrapper').count();
        for (let i = 0; i < total; i++) {
          const wrapper = page.locator('.ts-wrapper').nth(i);
          if (!(await wrapper.isVisible())) continue;
          await wrapper.scrollIntoViewIfNeeded();
          await wrapper.locator('.ts-control').click();
          await page.waitForTimeout(250);
          const inspect = (index) => page.evaluate((index) => {
            const w = document.querySelectorAll('.ts-wrapper')[index];
            const dd = [...document.querySelectorAll('.ts-dropdown')].find((d) => getComputedStyle(d).display !== 'none' && d.getBoundingClientRect().height > 0);
            if (!dd) return { error: 'no se abre' };
            const r = dd.getBoundingClientRect();
            const probe = document.elementFromPoint(r.left + r.width / 2, r.top + Math.min(r.height - 2, 12));
            return {
              underBody: dd.parentElement === document.body,
              insideViewportWidth: r.left >= -1 && r.right <= window.innerWidth + 1,
              onTop: !!probe && dd.contains(probe),
              inWrapper: w.contains(dd),
            };
          }, index);
          let report = await inspect(i);
          if (report.error) {
            // En un selector múltiple ya relleno el clic no siempre lo abre: se abre por API.
            await wrapper.evaluate((w) => w.previousElementSibling?.tomselect?.open());
            await page.waitForTimeout(400);
            report = await inspect(i);
          }
          // Los autocompletados remotos piden al menos dos letras antes de mostrar resultados.
          for (const term of ['an', 'ar', 'er', 'ma']) {
            if (!report.error) break;
            await page.keyboard.press('Control+a');
            await page.keyboard.type(term, { delay: 50 });
            await page.waitForTimeout(900);
            report = await inspect(i);
          }
          if (report.error) {
            skipped.push(`${label} #${i}`);   // sin opciones que mostrar: no hay desplegable que recortar
            await page.keyboard.press('Escape');
            continue;
          }
          checked++;
          if (report.error) problems.push(`${label} #${i}: ${report.error}`);
          else if (!report.underBody || report.inWrapper) problems.push(`${label} #${i}: el desplegable no cuelga de <body>, lo puede recortar su contenedor`);
          else if (!report.insideViewportWidth) problems.push(`${label} #${i}: el desplegable se sale de la pantalla`);
          else if (!report.onTop) problems.push(`${label} #${i}: el desplegable queda tapado por otro elemento`);
          await page.keyboard.press('Escape');
          await page.locator('body').click({ position: { x: 2, y: 2 } }).catch(() => {});
        }
      }
      if (skipped.length) console.log(`   (sin opciones, no comprobados: ${skipped.join(', ')})`);
      assert(checked > 0, 'no se ha encontrado ningún desplegable');
      assert(problems.length === 0, `desplegables con problemas (${problems.length} de ${checked}): ${problems.join('; ')}`);
    },
  },
  {
    name: 'otros popups (campana y estilos del editor): se ven enteros y no los tapa ni recorta nada',
    run: async (page) => {
      /** Un elemento «se ve entero» si cabe en la pantalla y sus esquinas y su centro no los tapa otro elemento. */
      const fullyVisible = (selector) => page.evaluate((sel) => {
        const el = [...document.querySelectorAll(sel)].find((e) => e.getBoundingClientRect().height > 0);
        if (!el) return { error: 'no se abre' };
        const r = el.getBoundingClientRect();
        const inside = r.left >= -1 && r.top >= -1 && r.right <= window.innerWidth + 1 && r.bottom <= window.innerHeight + 1;
        const points = [[r.left + 6, r.top + 6], [r.right - 6, r.top + 6], [r.left + r.width / 2, r.top + r.height / 2]];
        // La barra de depuración de Symfony (solo en desarrollo) no es parte de la aplicación.
        const debugBar = (t) => t.closest('.sf-toolbar, [id^="sfwdt"]');
        const covered = points.filter(([x, y]) => { const t = document.elementFromPoint(x, y); return !t || (!el.contains(t) && !debugBar(t)); }).length;
        return { inside, covered, rect: [Math.round(r.left), Math.round(r.top), Math.round(r.right), Math.round(r.bottom)], viewport: [window.innerWidth, window.innerHeight] };
      }, selector);

      const problems = [];
      for (const [label, size] of [['escritorio', { width: 1280, height: 800 }], ['móvil', { width: 390, height: 844 }]]) {
        await page.setViewportSize(size);

        await page.goto(`${BASE}/`, { waitUntil: 'networkidle' });
        await page.locator('[data-dropdown-target="menu"]').first().evaluate((m) => m.parentElement.querySelector('button').click());
        await page.waitForTimeout(300);
        let r = await fullyVisible('[data-dropdown-target="menu"]');
        if (r.error || !r.inside || r.covered) problems.push(`campana (${label}): ${JSON.stringify(r)}`);
      }
      await page.setViewportSize({ width: 1280, height: 800 });
      assert(problems.length === 0, `popups con problemas: ${problems.join('; ')}`);
    },
  },
  {
    name: 'editor con formato: viñetas, alineación, tabla y enlace se conservan al guardar',
    run: async (page) => {
      await openCompany(page);
      const button = (label) => page.locator(`.rich-box button[aria-label="${label}"]`);
      const text = page.locator('.rich-content[contenteditable="true"]');
      await text.click();
      await page.keyboard.press('ControlOrMeta+a');
      await page.keyboard.press('Delete');
      await button('Centrar').click();
      await page.keyboard.type('Contacto');
      await page.keyboard.press('Enter');
      await button('Alinear a la izquierda').click();
      await button('Lista con viñetas').click();
      await page.keyboard.type('Lunes');
      await page.keyboard.press('Enter');
      await page.keyboard.press('Enter');
      await button('Enlace').click();
      await page.locator('.rich-url').fill('example.com');
      await page.keyboard.press('Enter');
      await page.keyboard.press('Enter');
      assert(!(await visible(page, '.rich-box button[aria-label="Añadir fila"]')), 'las acciones de tabla no deberían verse fuera de una tabla');
      await button('Insertar tabla').click();
      await page.keyboard.type('Nombre');
      await page.locator('.rich-box button[aria-label="Añadir columna"]').click();

      await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle' }),
        page.evaluate(() => document.querySelector('textarea[name="contact_information"]').form.requestSubmit()),
      ]);
      await openCompany(page);
      const saved = await page.evaluate(() => document.querySelector('textarea[name="contact_information"]').defaultValue);
      assert(saved.includes('<p style="text-align: center">Contacto</p>'), `se pierde la alineación: ${saved}`);
      assert(/<ul><li><p[^>]*>Lunes<\/p><\/li><\/ul>/.test(saved), `se pierden las viñetas: ${saved}`);
      assert(saved.includes('href="https://example.com"'), `se pierde el enlace: ${saved}`);
      assert((saved.match(/<th/g) ?? []).length === 3 && saved.includes('Nombre'), `se pierde la tabla: ${saved}`);
      assert((await page.locator('.rich-content th').count()) === 3, 'la tabla guardada no se vuelve a abrir en el editor');
    },
  },
  {
    name: 'requisitos de la contraseña: se marcan mientras se escribe',
    run: async (page) => {
      await page.goto(`${BASE}/perfil`, { waitUntil: 'networkidle' });
      const met = () => page.locator('.password-rules li.is-met').evaluateAll((l) => l.map((e) => e.dataset.rule).join(','));
      const expect = async (value, what) => assert((await met()) === value, `${what}: se cumplen «${await met()}» y se esperaba «${value}»`);
      await expect('', 'vacía');
      await page.fill('#new_password', 'corta');
      await expect('username', 'corta');
      await page.fill('#new_password', 'mi clave de ADMIN');
      await expect('length', 'con el nombre de usuario');
      await page.fill('#new_password', 'caballo pila grapa');
      await expect('length,username', 'sin confirmar');
      await page.fill('#new_password_confirm', 'caballo pila grapa');
      await expect('length,username,match', 'correcta');
    },
  },
  {
    name: 'cambios sin guardar: avisa al salir solo si los hay',
    run: async (page) => {
      let warnings = 0;
      const onDialog = async (dialog) => { warnings += dialog.type() === 'beforeunload' ? 1 : 0; await dialog.accept(); };
      page.on('dialog', onDialog);
      try {
        const leave = async () => { await page.goto(`${BASE}/empresas`, { waitUntil: 'networkidle' }); };
        await openCompany(page);
        await page.waitForTimeout(700);
        await leave();
        assert(warnings === 0, 'avisa sin haber cambiado nada');

        await openCompany(page);
        await page.waitForTimeout(700);
        const city = page.locator('#city');
        const original = await city.inputValue();
        await city.pressSequentially('X');
        await city.fill(original);
        await leave();
        assert(warnings === 0, 'avisa aunque el campo se ha dejado como estaba');

        await openCompany(page);
        await page.waitForTimeout(700);
        await city.pressSequentially('X');
        await leave();
        assert(warnings === 1, 'no avisa al perder un cambio');

        await openCompany(page);
        await page.waitForTimeout(700);
        await page.locator('.rich-content[contenteditable="true"]').click();
        await page.keyboard.type('nota');
        await leave();
        assert(warnings === 2, 'no avisa al perder un cambio del editor con formato');

        await openCompany(page);
        await page.waitForTimeout(700);
        await page.locator('#city').fill(`${original} `);
        await Promise.all([
          page.waitForNavigation({ waitUntil: 'networkidle' }),
          page.evaluate(() => document.querySelector('#city').form.requestSubmit()),
        ]);
        assert(warnings === 2, 'avisa al guardar');
      } finally {
        page.off('dialog', onDialog);
      }
    },
  },
  {
    name: 'detalle de la estancia en el móvil: todo lo que se pulsa mide al menos 44 px',
    run: async (page) => {
      await page.setViewportSize({ width: 390, height: 844 });
      try {
        for (const stay of [DAW_STAY, 'compartida']) {
          await openStay(page, stay);
          const small = await page.evaluate(() => [...document.querySelectorAll('main button, main a.inline-flex, main input[type="checkbox"], main select, main nav a')]
            .filter((e) => e.offsetParent !== null && !e.closest('.sr-only, .ts-wrapper, .tomselected') && !e.classList.contains('tomselected'))
            .map((e) => [e, (e.closest('label') ?? e).getBoundingClientRect()])
            .filter(([, r]) => r.width > 0 && (r.width < 43.5 || r.height < 43.5))
            .map(([e, r]) => `${e.getAttribute('aria-label') || e.textContent.trim().slice(0, 30)} ${Math.round(r.width)}×${Math.round(r.height)}`));
          assert(small.length === 0, `${stay}: ${small.length} pequeños: ${small.slice(0, 5).join(', ')}`);
        }
      } finally {
        await page.setViewportSize({ width: 1440, height: 900 });
      }
    },
  },
  {
    name: 'calendario en otras aplicaciones: genera la dirección, la muestra una vez y la desactiva',
    run: async (page) => {
      await page.goto(`${BASE}/calendario`, { waitUntil: 'networkidle' });
      await page.click('a[href="/calendario/suscripcion"]');
      await page.click('button[formaction$="/generar"]');
      await page.waitForLoadState('networkidle');
      const url = await page.inputValue('#feed-url');
      const ics = await (await page.request.get(url)).text();
      assert(ics.startsWith('BEGIN:VCALENDAR') && ics.includes('BEGIN:VEVENT'), 'la dirección no devuelve un calendario con estancias');
      await auditA11y(page, 'suscripcion-calendario', '/calendario/suscripcion');
      assert((await page.locator('#feed-url').count()) === 0, 'la dirección se vuelve a mostrar');
      await page.click('button[formaction$="/desactivar"]');
      await page.waitForLoadState('networkidle');
      assert((await page.request.get(url)).status() === 404, 'la dirección sigue funcionando tras desactivarla');
    },
  },
  {
    name: 'tema oscuro: se elige en el perfil, llega a los desplegables y respeta el papel de los informes',
    run: async (page) => {
      const themeIs = (theme) => page.waitForFunction((t) => document.documentElement.dataset.themeApplied === t, theme);
      const choose = async (value) => {
        await page.goto(`${BASE}/perfil/ajustes`, { waitUntil: 'networkidle' });
        await page.locator('select[data-setting-key="display.theme"]').selectOption(value);
      };
      const style = (locator, property) => locator.evaluate((el, p) => getComputedStyle(el)[p], property);
      const shot = async (name) => { if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/tema-${name}.png` }); };
      try {
        await choose('dark');
        await themeIs('dark');

        await page.goto(`${BASE}/estancias`, { waitUntil: 'networkidle' });
        const control = page.locator('.ts-wrapper.single .ts-control').first();
        assert((await style(control, 'backgroundImage')) === 'none', 'el desplegable conserva el degradado claro de TomSelect');
        await control.click();
        const dropdown = page.locator('.ts-dropdown:visible').first();
        await dropdown.waitFor();
        await page.waitForTimeout(300);
        for (const part of [control, dropdown]) {
          const background = await style(part, 'backgroundColor');
          assert(background === 'rgb(27, 23, 35)', `el desplegable abierto no es oscuro: ${background}`);
        }
        await shot('desplegable');

        await page.goto(`${BASE}/mi-centro/ajustes`, { waitUntil: 'networkidle' });
        const paper = page.locator('.report-layout').first();
        await paper.scrollIntoViewIfNeeded();
        assert((await style(paper, 'backgroundColor')) === 'rgb(255, 255, 255)', 'el editor de los informes no está sobre papel blanco');
        await shot('informes');

        await openStay(page, DAW_STAY);
        await page.locator('a[data-action="position-panel#open"]:visible').nth(1).click();
        const frame = page.frameLocator('dialog.side-panel iframe');
        await frame.locator('#details').waitFor();
        assert((await style(frame.locator('html'), 'colorScheme')) === 'dark', 'el panel lateral no sigue el tema');
        await page.waitForTimeout(400);
        await shot('panel');
      } finally {
        await choose('__default__');
        await themeIs('light');
      }
    },
  },
  {
    name: 'editar un puesto en el panel lateral: avisa si hay cambios sin guardar, guarda y actualiza la estancia',
    run: async (page) => {
      const url = `${BASE}${await openStay(page, DAW_STAY)}`;
      const dialog = page.locator('dialog.side-panel');
      const frame = page.frameLocator('dialog.side-panel iframe');
      const isOpen = () => dialog.evaluate((d) => d.open);
      const closed = () => page.waitForFunction(() => !document.querySelector('dialog.side-panel').open);
      const link = page.locator('a[data-action="position-panel#open"]:visible').first();
      const open = async () => {
        await link.click();
        await frame.locator('#details').waitFor();
        await page.waitForFunction(() => !document.querySelector('dialog.side-panel').classList.contains('is-loading'));
      };
      let answer = true;
      let asked = 0;
      const onDialog = (d) => { asked += 1; (answer ? d.accept() : d.dismiss()).catch(() => {}); };
      page.on('dialog', onDialog);
      try {
        await open();
        assert((await frame.locator('aside').count()) === 0, 'el panel lleva los menús de la aplicación');
        if (process.env.SHOTS) { await page.waitForTimeout(400); await page.screenshot({ path: `${process.env.SHOTS}/panel.png` }); }
        await frame.locator('#details').click();
        await page.keyboard.press('Escape');
        await closed();
        assert(asked === 0, 'pregunta al cerrar aunque no haya cambios');

        await open();
        await frame.locator('#details').click();
        await page.keyboard.type('Nota del panel');
        answer = false;
        await dialog.locator('button[aria-label="Cerrar"]').click();
        await page.waitForTimeout(400);
        assert(asked === 1 && (await isOpen()), `con cambios sin guardar se cierra sin preguntar (${asked} avisos)`);
        assert((await frame.locator('#details').inputValue()).includes('Nota del panel'), 'se pierde lo escrito al seguir editando');

        // Lo que hacen los demás redibuja la estancia: no debe tocar el panel.
        const redrawn = () => page.waitForResponse((r) => r.url().includes('/_components/StayDetailComponent') && r.ok());
        await Promise.all([redrawn(), page.evaluate(() => document.querySelector('[data-controller~="position-panel"]').dispatchEvent(new CustomEvent('position-panel:saved')))]);
        await page.waitForTimeout(300);
        assert((await isOpen()) && (await frame.locator('#details').inputValue()).includes('Nota del panel'), 'una actualización de la estancia afecta al panel');

        await Promise.all([redrawn(), frame.locator('button[type="submit"]').click()]);
        await closed();
        assert(asked === 1, 'pregunta al guardar');
        assert(page.url() === url, `se sale de la estancia: ${page.url()}`);
        assert((await page.locator('[data-position-panel-target="status"]').textContent()).includes('actualizado'), 'no se anuncia que se ha guardado');
        await open();
        assert((await frame.locator('#details').inputValue()).includes('Nota del panel'), 'no se ha guardado');
        await frame.locator('[data-panel-close]').click();
        await closed();

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(url, { waitUntil: 'networkidle' });
        const href = await page.locator('a[data-action="position-panel#open"]').first().getAttribute('href');
        await Promise.all([page.waitForURL(`${BASE}${href}`), page.locator('a[data-action="position-panel#open"]:visible').first().click()]);
      } finally {
        page.off('dialog', onDialog);
        await page.setViewportSize({ width: 1440, height: 900 });
      }
    },
  },
  {
    name: 'encabezado y pie de los informes: se editan con vista previa, solo se guardan si cambian y se restauran',
    run: async (page) => {
      const footer = '#setting-reports_footer';
      const editable = `${footer} .report-layout`;
      const preview = `${footer} [data-report-layout-target="preview"]`;
      const saves = [];
      const track = (r) => { if (r.url().includes('/_components/SettingsComponent/save')) saves.push(r.postData()); };
      const saved = (action) => Promise.all([page.waitForResponse((r) => r.url().includes('/_components/SettingsComponent/save') && r.ok()), action()]);
      const open = async () => {
        await page.goto(`${BASE}/mi-centro/ajustes`, { waitUntil: 'networkidle' });
        await page.waitForSelector(editable);
      };
      page.on('request', track);
      try {
        await open();
        assert((await page.innerText(preview)).includes('Generado con Nexo FP el'), 'la vista previa no rellena los campos');
        // La letra del PDF, cargada de verdad: check() también sería cierto si nadie la hubiera declarado.
        const fonts = await page.evaluate(async () => (await document.fonts.load("12px 'Source Sans Pro'")).map((f) => f.status));
        assert(fonts.length === 1 && fonts[0] === 'loaded', `la vista previa no carga Source Sans Pro (${fonts})`);
        await page.click(editable);
        await page.click('h1');
        await page.waitForTimeout(900);
        assert(saves.length === 0, 'entrar y salir sin cambiar nada guarda una copia');

        await page.click(editable);
        await page.keyboard.press('Control+End');
        await page.keyboard.press('End');
        await saved(async () => {
          await page.keyboard.type(' · ');
          await page.selectOption(`${footer} select[aria-label="Insertar campo…"]`, 'city');
        });
        const [written, shown] = [await page.innerText(editable), await page.innerText(preview)];
        assert(/·\s*\{city\}/.test(written) && /·\s*\p{L}/u.test(shown), `el campo insertado no se ve: «${written}» y en la vista previa «${shown}»`);
        await page.click(`${footer} button[aria-label="Insertar tabla"]`);
        await page.click(`${footer} button[aria-label="Poner o quitar líneas"]`);
        if (process.env.SHOTS) await page.locator(footer).screenshot({ path: `${process.env.SHOTS}/pie.png` });
        await saved(() => page.click('h1'));
        await open();
        assert((await page.innerText(editable)).includes('{city}'), 'no se ha guardado');
        assert((await page.locator(`${editable} td`).first().evaluate((e) => e.style.borderStyle)) !== 'solid', 'la tabla no se guarda sin líneas');

        await page.setInputFiles('#setting-reports_logo', { name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64') });
        await page.waitForSelector('text=Imagen guardada.');
        await page.waitForSelector('#setting-reports_header_logos [data-report-layout-target="preview"] img');
        await submitWith(page, page.locator('form[action$="/reports.logo"] button[name="remove"]'));

        await saved(() => page.click(`${footer} button[aria-label="Restaurar el predeterminado"]`));
        await open();
        assert(!(await page.innerText(editable)).includes('{city}'), 'no se ha restaurado');
      } finally {
        page.off('request', track);
      }
    },
  },
  {
    name: 'verificación en dos pasos: se activa, se pide al entrar y se desactiva',
    run: async (page) => {
      const setting = async (value) => {
        await page.goto(`${BASE}/admin/ajustes`, { waitUntil: 'networkidle' });
        await Promise.all([
          page.waitForResponse((r) => r.request().method() === 'POST' && r.ok()),
          page.selectOption('select[data-setting-key="security.two_factor"]', value),
        ]);
      };
      const path = '/perfil/verificacion-en-dos-pasos';
      await setting('true');
      await auditA11y(page, 'dos-pasos', path);
      const secret = (await page.innerText('[data-testid="two-factor-secret"]')).replace(/\s/g, '');
      await page.fill('#enable-code', totp(secret));
      await page.fill('#enable-password', 'admin');
      await submitWith(page, page.locator('[data-testid="two-factor-enable"]'));
      const recovery = await page.locator('[data-testid="two-factor-codes"] li').first().innerText();

      const other = await browser.newContext();
      try {
        await watchCsp(other);
        const login = await other.newPage();
        await signIn(login);
        assert(login.url().endsWith('/2fa'), `tras la contraseña no se pide el código: ${login.url()}`);
        await auditA11y(login, 'dos-pasos-acceso', '/2fa');
        await login.fill('#_auth_code', totp(secret));
        await submitWith(login, login.locator('[data-testid="two-factor-form"] button'));
        assert(!login.url().includes('/2fa'), 'el código correcto no deja entrar');
      } finally {
        await other.close();
      }

      await page.fill('#disable-code', recovery);
      await submitWith(page, page.locator('[data-testid="two-factor-disable"]'));
      assert(await visible(page, '[data-testid="two-factor-setup"]'), 'no se ha desactivado');
      await setting('__default__');
    },
  },
  {
    name: 'sustituir a un docente: se elige, recibe lo suyo y al terminar lo devuelve',
    run: async (page) => {
      const list = `${BASE}/admin/centros/${await centreId(page)}/docentes-curso`;
      const row = page.locator('tbody tr', { hasText: 'diego.romero' });
      const search = async () => {
        await page.goto(list, { waitUntil: 'networkidle' });
        await page.fill('input[type="search"][data-model]', 'Romero');
        await page.waitForTimeout(1200);
      };
      await search();
      await row.locator('a[href$="/sustituir"]').click();
      await page.waitForSelector('#substitute + .ts-wrapper');
      await auditA11y(page, 'sustituir-docente', async () => {});
      await page.locator('.ts-control').click();
      await page.locator('.ts-dropdown .option[data-value]:not([data-value=""])').first().click();
      await submitWith(page, page.locator('main button[type="submit"]'));
      assert((await page.locator('[data-testid="substitution-returned"] li').count()) > 0, 'el sustituto no ha recibido nada');
      await auditA11y(page, 'gestionar-sustitucion', async () => {});

      await search();
      assert((await row.innerText()).includes('Le sustituye'), 'el listado no dice quién le sustituye');
      await row.locator('a[href*="/sustituciones/"]').click();
      await page.waitForLoadState('networkidle');
      await page.locator('main .js-confirm-trigger').click();
      const accept = page.locator('dialog button, [role="dialog"] button', { hasText: 'Terminar sustitución' });
      await submitWith(page, accept);
      await search();
      assert(await row.locator('a[href$="/sustituir"]').isVisible(), 'la sustitución no ha terminado');
    },
  },
  {
    name: '«Acceder como» y volver: formularios con token',
    run: async (page) => {
      await page.goto(`${BASE}/admin/docentes`, { waitUntil: 'networkidle' });
      const form = page.locator('form[action="/acceder-como"]').first();
      const username = await form.locator('input[name="_switch_user"]').inputValue();
      await submitWith(page, form.locator('button'));
      await page.goto(`${BASE}/perfil`, { waitUntil: 'networkidle' });
      assert((await page.locator('aside').innerText()).includes(`@${username}`), `no se ha accedido como ${username}`);
      await submitWith(page, page.locator('aside form[action="/acceder-como"] button'));
      await page.goto(`${BASE}/perfil`, { waitUntil: 'networkidle' });
      assert((await page.locator('aside').innerText()).includes('@admin'), 'no se ha vuelto al administrador');
      await selectCentre(page);
    },
  },
];

// ── Accesibilidad (axe-core) ────────────────────────────────────────────────
const A11Y_PAGES = [
  ['inicio', '/'],
  ['estancias', '/estancias'],
  ['empresas', '/empresas'],
  ['mi-centro', '/mi-centro'],
  ['revision-datos', '/mi-centro/revision-datos'],
  ['calendario', '/calendario'],
  ['detalle-estancia', async (page) => openStay(page, DAW_STAY)],
  ['detalle-estancia-reparto', async (page) => openStay(page, 'compartida')],   // con el reparto por docente
  ['perfil', '/perfil'],
  ['ajustes', '/perfil/ajustes'],
  ['ajustes-del-centro', '/mi-centro/ajustes'],
  ['empresa', async (page) => {
    await page.goto(`${BASE}/empresas`, { waitUntil: 'networkidle' });
    await page.goto(`${BASE}${await page.locator('a[href^="/empresas/0"]').first().getAttribute('href')}`, { waitUntil: 'networkidle' });
  }],
  ['administracion', '/admin'],
  ['administracion-centros', '/admin/centros'],
  ['registro-actividad', '/admin/registro-actividad'],
  ['docentes-del-centro', async (page) => page.goto(`${BASE}/admin/centros/${await centreId(page)}/docentes-curso`, { waitUntil: 'networkidle' })],
  ['estudiantes', async (page) => page.goto(`${BASE}/admin/centros/${await centreId(page)}/estudiantes`, { waitUntil: 'networkidle' })],
  ['oferta-formativa', async (page) => page.goto(`${BASE}/admin/centros/${await centreId(page)}/familias`, { waitUntil: 'networkidle' })],
  ['editar-centro', async (page) => page.goto(`${BASE}/admin/centros/${await centreId(page)}`, { waitUntil: 'networkidle' })],
];

/** Identificador del centro de las fixtures, tomado del primer enlace de administración de /mi-centro. */
async function centreId(page) {
  await page.goto(`${BASE}/mi-centro`, { waitUntil: 'networkidle' });
  const href = await page.locator('a[href*="/admin/centros/"]').first().getAttribute('href');
  return href.match(/centros\/([0-9a-f-]{36})/)[1];
}

async function auditA11y(page, name, target, mobile = false) {
  if (typeof target === 'function') await target(page);
  else await page.goto(`${BASE}${target}`, { waitUntil: 'networkidle' });
  // Las animaciones de entrada (fundidos) mezclan los colores con el fondo y falsean el contraste.
  await page.waitForTimeout(1500);
  await page.addScriptTag({ content: AXE });
  // En móvil se añade WCAG 2.2 AA (tamaño mínimo de los objetivos táctiles, 24 px).
  const tags = mobile ? ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] : ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
  const result = await page.evaluate(async (tags) => {
    // La barra de depuración de Symfony (solo en desarrollo) no es parte de la aplicación.
    document.querySelectorAll('.sf-toolbar, .sf-toolbarreset, #sfMiniToolbar, [id^="sfwdt"]').forEach((e) => e.remove());
    const r = await window.axe.run(document, {
      runOnly: { type: 'tag', values: tags },
    });
    return r.violations.map((v) => {
      // Para el contraste se resumen los pares de colores distintos (texto sobre fondo) y cuántas veces salen.
      const pairs = {};
      if (v.id === 'color-contrast') {
        for (const n of v.nodes) {
          const d = n.any[0]?.data;
          if (d) {
            const k = `${d.fgColor} sobre ${d.bgColor} (${d.contrastRatio}, mín. ${d.expectedContrastRatio}) p. ej. ${n.html.slice(0, 110).replace(/\s+/g, ' ')}`;
            pairs[k] = (pairs[k] ?? 0) + 1;
          }
        }
      }
      return { id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 3).map((n) => n.target.join(' ')), count: v.nodes.length, pairs };
    });
  }, tags);
  const serious = result.filter((v) => v.impact === 'serious' || v.impact === 'critical');
  for (const v of result) {
    const mark = serious.includes(v) ? '❌' : '⚠️ ';
    console.log(`     ${mark} [${v.impact}] ${v.id} (${v.count}): ${v.help} → ${v.nodes.join(' | ')}`);
    for (const [pair, n] of Object.entries(v.pairs).sort((a, b) => b[1] - a[1]).slice(0, 8)) console.log(`          ${n}× ${pair}`);
  }
  assert(serious.length === 0, `${serious.length} violación(es) grave(s) de accesibilidad en «${name}»`);
}

// ── Ejecución ───────────────────────────────────────────────────────────────
const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
const jsErrors = [];
page.on('pageerror', (e) => jsErrors.push(e.message));
// Lo que bloquearía la Content-Security-Policy en observación (la barra de depuración de Symfony no cuenta).
const cspViolations = new Set();
async function watchCsp(context) {
  await context.exposeFunction('reportCspViolation', (v) => cspViolations.add(v));
  await context.addInitScript(() => document.addEventListener('securitypolicyviolation', (e) => {
    if (!`${e.blockedURI} ${e.sourceFile}`.includes('_wdt') && !`${e.blockedURI} ${e.sourceFile}`.includes('_profiler')) {
      window.reportCspViolation(`${e.effectiveDirective} ${e.blockedURI} en ${location.pathname.replace(/[0-9a-f-]{36}/g, '…')} (${e.sourceFile}:${e.lineNumber})`);
    }
  }));
}
await watchCsp(ctx);

await signIn(page);
if (page.url().includes('/centro')) {
  await page.locator(`button:has-text("${CENTRE}")`).first().click();
  await page.waitForLoadState('networkidle');
}

const failures = [];
let position = 0;
async function check(label, fn) {
  if (only && !label.includes(only)) return;
  if (position++ % shards !== shard - 1) return;
  try {
    await fn();
    console.log('✅', label);
  } catch (e) {
    failures.push(label);
    console.error('❌', label, '—', e.message.split('\n')[0]);
  }
}

for (const t of TESTS) await check(t.name, () => t.run(page));
for (const [name, target] of A11Y_PAGES) await check(`a11y: ${name}`, () => auditA11y(page, name, target));

// Las mismas pantallas y las de acceso con el tema oscuro, que sigue al dispositivo mientras nadie elija otro.
await page.emulateMedia({ colorScheme: 'dark' });
for (const [name, target] of A11Y_PAGES) {
  await check(`a11y tema oscuro: ${name}`, async () => {
    await auditA11y(page, name, target);
    const background = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    assert(background === 'rgb(19, 16, 26)', `la página no está oscura: ${background}`);
    if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/oscuro-${name}.png` });
  });
}
await check('a11y tema oscuro: inicio de sesión', async () => {
  const other = await browser.newContext({ colorScheme: 'dark' });
  try {
    const login = await other.newPage();
    await auditA11y(login, 'inicio-de-sesion', '/login');
    if (process.env.SHOTS) await login.screenshot({ path: `${process.env.SHOTS}/oscuro-login.png` });
  } finally {
    await other.close();
  }
});
await page.emulateMedia({ colorScheme: 'light' });

// Móvil (iPhone 12/13): mismas pantallas, más desbordamiento horizontal y tamaño de los objetivos táctiles.
await page.setViewportSize({ width: 390, height: 844 });
for (const [name, target] of A11Y_PAGES) {
  await check(`a11y móvil: ${name}`, async () => {
    await auditA11y(page, name, target, true);
    const overflow = await page.evaluate(() => {
      const scrollers = [document.documentElement, ...document.querySelectorAll('main, body > div')];
      const width = Math.max(...scrollers.map((e) => e.scrollWidth - e.clientWidth));
      // Elementos visibles que sobresalen por la derecha (salvo dentro de un contenedor con scroll propio).
      const inScroller = (e) => { for (let p = e.parentElement; p; p = p.parentElement) { if (/(auto|scroll)/.test(getComputedStyle(p).overflowX) && p !== document.documentElement && p !== document.body) return true; } return false; };
      const culprits = [...document.querySelectorAll('main *')]
        .filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.right > window.innerWidth + 1 && getComputedStyle(e).position !== 'fixed' && !inScroller(e); })
        .slice(0, 3).map((e) => `${e.tagName.toLowerCase()}.${String(e.className).split(' ').slice(0, 4).join('.')}`);
      return { width, culprits };
    });
    assert(overflow.width <= 1, `la página desborda horizontalmente ${overflow.width}px: ${overflow.culprits.join(' | ')}`);
  });
}

// De todas las páginas recorridas hasta aquí, sea cual sea el filtro.
const label = 'Content-Security-Policy: nada de lo recorrido la incumple';
if (cspViolations.size === 0) {
  console.log('✅', label);
} else {
  failures.push(label);
  console.error('❌', label, '—', [...cspViolations].slice(0, 10).join('\n   '));
}

// Usabilidad móvil (solo informa, no falla): objetivos táctiles pequeños y campos que provocan zoom en iOS.
if (shard === 1 && (!only || 'ux móvil'.includes(only) || only === 'ux')) {
  for (const [name, target] of A11Y_PAGES) {
    if (typeof target === 'function') await target(page); else await page.goto(`${BASE}${target}`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(800);
    const found = await page.evaluate(() => {
      const visible = (e) => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && !e.closest('.sr-only, [hidden], .hidden'); };
      const label = (e) => `${e.tagName.toLowerCase()} «${(e.getAttribute('aria-label') || e.textContent || e.getAttribute('name') || '').trim().replace(/\s+/g, ' ').slice(0, 30)}»`;
      const small = [...document.querySelectorAll('main a[href], main button, main [role="button"], main summary, main input[type="checkbox"], main input[type="radio"], aside a, header a, header button')]
        // Una casilla dentro de su etiqueta se pulsa en toda la etiqueta.
        .filter(visible).filter((e) => { const r = (e.closest('label') ?? e).getBoundingClientRect(); return r.height < 36 || r.width < 36; })
        .map((e) => { const r = e.getBoundingClientRect(); return `${label(e)} ${Math.round(r.width)}×${Math.round(r.height)}`; });
      const zoom = [...document.querySelectorAll('main input:not([type=checkbox]):not([type=radio]):not([type=hidden]), main select, main textarea')]
        .filter(visible).filter((e) => parseFloat(getComputedStyle(e).fontSize) < 16)
        .map((e) => label(e) + ' ' + getComputedStyle(e).fontSize);
      const tiny = [...document.querySelectorAll('main *')].filter((e) => e.children.length === 0 && e.textContent.trim() && visible(e) && parseFloat(getComputedStyle(e).fontSize) < 11)
        .map((e) => label(e) + ' ' + getComputedStyle(e).fontSize);
      return { small, zoom, tiny };
    });
    const parts = [];
    if (found.small.length) parts.push(`${found.small.length} objetivos <36px: ${[...new Set(found.small)].slice(0, 6).join(', ')}`);
    if (found.zoom.length) parts.push(`${found.zoom.length} campos <16px (zoom iOS): ${[...new Set(found.zoom)].slice(0, 4).join(', ')}`);
    if (found.tiny.length) parts.push(`${found.tiny.length} textos <11px: ${[...new Set(found.tiny)].slice(0, 4).join(', ')}`);
    console.log(parts.length ? `📱 ${name}: ${parts.join(' | ')}` : `📱 ${name}: sin hallazgos`);
  }
}
await page.setViewportSize({ width: 1440, height: 900 });
await check('sin errores de JavaScript en las páginas visitadas', async () => {
  assert(jsErrors.length === 0, `errores de JavaScript: ${jsErrors.slice(0, 3).join(' | ')}`);
});
// La última: deja el navegador sin sesión.
await check('«Cerrar sesión» cierra la sesión', async () => {
  await page.goto(`${BASE}/perfil`, { waitUntil: 'networkidle' });
  const button = page.locator('aside form[action="/logout"] button');
  await button.scrollIntoViewIfNeeded();
  const covers = () => button.evaluate((b) => {
    const r = b.getBoundingClientRect();
    const top = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return b.contains(top) ? '' : (top?.closest('[class]')?.className ?? 'nada');
  });
  const cover = await covers();
  // La barra de depuración de Symfony (solo en desarrollo) tapa el pie de la barra lateral.
  assert(cover === '' || cover.includes('sf-'), `algo tapa el botón: ${cover}`);
  await page.evaluate(() => document.querySelectorAll('.sf-toolbar, .sf-toolbarreset, .sf-minitoolbar').forEach((e) => e.remove()));
  await submitWith(page, button);
  await page.goto(`${BASE}/perfil`, { waitUntil: 'networkidle' });
  assert(page.url().endsWith('/login'), `sigue habiendo sesión: ${page.url()}`);
});

await browser.close();
if (failures.length) { console.error(`\n${failures.length} comprobación(es) fallida(s).`); process.exit(1); }
console.log('\nTodo correcto.');
