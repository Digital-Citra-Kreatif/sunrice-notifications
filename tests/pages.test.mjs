// The pages from their sources, drawn with a small stand-in for React, Inertia and the panel's components.
import assert from "node:assert/strict";
import { beforeEach, test } from "node:test";
import { build } from "esbuild";

const pages = {};
const listeners = {};
let url, props, effects, seen, calls;

const createElement = (type, given, ...children) => ({
  type,
  props: { ...given, children },
});
const react = {
  createElement,
  Fragment: "fragment",
  useState: (start) => [typeof start === "function" ? start() : start, () => {}],
  useRef: (current) => ({ current }),
  useEffect: (effect) => effects.push(effect),
};
const hooks = {
  useBreadcrumbs: () => {},
  useUnsavedChanges: () => {},
  useConfirm: () => [(...asked) => calls.asked.push(asked), null],
  formatDateTime: (iso) => `date:${iso}`,
};
const router = {
  on: (event, listener) => (listeners[event] = listener),
  reload: () => calls.reloads++,
  replace: (visit) => calls.replaced.push(visit),
  post: () => {},
};
const useForm = (data) => ({
  data,
  errors: {},
  isDirty: true,
  setData: () => {},
  setDefaults: () => {},
  clearErrors: () => {},
});

globalThis.document = { documentElement: { lang: "en" } };
globalThis.window = {
  addEventListener: (event, listener) => (listeners[event] = listener),
  Sunrice: {
    t: (text, values = {}) =>
      text.replace(/:([a-z]+)/g, (all, name) => values[name] ?? all),
    adminUrl: (path) => `/admin/${path}`,
    registerPage: (name, page) => (pages[name] = page),
    modules: {
      react,
      "@inertiajs/react": {
        router,
        useForm,
        usePage: () => ({ url, props: {} }),
        Head: "Head",
        Link: "Link",
      },
      "@imajiner/admin-sdk/ui": new Proxy(hooks, {
        get: (all, name) => all[name] ?? name,
      }),
    },
  },
};
const { outputFiles } = await build({
  entryPoints: ["resources/admin.jsx"],
  bundle: true,
  write: false,
  format: "esm",
  jsx: "transform",
});
await import(
  `data:text/javascript;base64,${Buffer.from(outputFiles[0].contents).toString("base64")}`
);

/** Draws everything, also what is in other props than the children, and notes each element. */
function draw(node) {
  if (Array.isArray(node)) return node.map(draw).join("");
  if (node === null || typeof node !== "object")
    return typeof node === "string" || typeof node === "number" ? `${node}` : "";
  if (!node.type) return "";
  if (typeof node.type === "function")
    return draw(
      node.type({
        ...node.props,
        children:
          node.props.children.length === 1
            ? node.props.children[0]
            : node.props.children,
      }),
    );
  seen.push(node);
  const { children, ...rest } = node.props;
  return (
    Object.values(rest)
      .filter((value) => value?.type)
      .map(draw)
      .join("") +
    // LanguageTabs draws one for each language.
    draw(children.map((c) => (typeof c === "function" ? c("en") : c)))
  );
}
/** Opens a page as the browser does: its effects run once it is drawn. */
function open(name, address, given) {
  [url, props, effects, seen] = [address, given, [], []];
  const text = draw(createElement(pages[name], props));
  effects.forEach((effect) => effect());
  return text;
}
const all = (type) => seen.filter((node) => node.type === type);
const one = (type) => all(type)[0]?.props ?? assert.fail(`There is no ${type}.`);

const event = (label) => ({
  label,
  types: {},
  recipients: ["guest"],
  attachments: [],
  labels: { fields: {}, recipients: { guest: "Guest" }, attachments: {} },
  choices: {},
  overlap: `All about ${label}`,
  others: 0,
});
const rule = (of, name) => ({
  event: of,
  name,
  enabled: true,
  messages: { en: { subject: "", preheader: "", heading: "", body: "" } },
  to: ["guest"],
  roles: [],
  addresses: [],
  files: [],
  match: "all",
  conditions: [],
});
const list = {
  view: "rules",
  events: { "a.one": event("One"), "a.two": event("Two") },
  rules: {
    1: rule("a.one", "First"),
    2: rule("a.one", "Second"),
    3: rule("a.two", "Third"),
  },
  versions: {},
  can: { manage: true, history: true },
};
const sent = {
  view: "history",
  can: { manage: true },
  history: ["sent", "failed"].map((status, id) => ({
    id,
    status,
    event: `a.${status}`,
    label: `Mail ${status}`,
    created_at: "2026-10-19T14:30:00Z",
  })),
};
const LIST = "/admin/email-notifications";
const rows = () => all("TableRow").length - 1;

beforeEach(() => {
  calls = { reloads: 0, replaced: [], asked: [] };
});

for (const [view, given] of Object.entries({ list, history: sent }))
  test(`the ${view} asks for what is there now after Back, and only then`, () => {
    open("Notifications/Index", LIST, given);
    assert.equal(calls.reloads, 0);
    listeners.popstate();
    open("Notifications/Index", LIST, given);
    assert.equal(calls.reloads, 1);
    // Following a link gets a new page by itself.
    listeners.start();
    open("Notifications/Index", LIST, given);
    assert.equal(calls.reloads, 1);
  });

test("the search and the filters are in the address", () => {
  open("Notifications/Index", `${LIST}?search=th&event=a.two`, list);
  assert.equal(rows(), 1);
  assert.equal(one("SearchInput").value, "th");
  one("SearchInput").onSearch("a & b");
  assert.equal(calls.replaced[0].url, `${LIST}?search=a+%26+b&event=a.two`);

  open("Notifications/Index", `${LIST}?view=history&status=failed`, sent);
  assert.equal(rows(), 1);
  const [, status] = all("Select");
  status.props.onValueChange("__all");
  assert.equal(calls.replaced[1].url, `${LIST}?view=history`);
});

test("a list without a match offers to clear the filters, and an empty one doesn't", () => {
  open("Notifications/Index", `${LIST}?search=zzz`, list);
  one("NothingMatches").onClear();
  open("Notifications/Index", `${LIST}?view=history&event=gone`, sent);
  one("NothingMatches").onClear();
  assert.deepEqual(
    calls.replaced.map((visit) => visit.url),
    [LIST, `${LIST}?view=history`],
  );

  assert.match(
    open("Notifications/Index", LIST, { ...list, rules: {} }),
    /No email notifications yet/,
  );
  assert.equal(all("NothingMatches").length, 0);
});

test("the list says shortly how many are active, and the event's own sentence is behind it", () => {
  open("Notifications/Index", LIST, list);
  assert.deepEqual(
    [all("PopoverTrigger"), all("PopoverContent")].map((found) =>
      found.map((node) => node.props.children.join("")),
    ),
    [["2 active for this event"], ["All about One"]],
  );
  assert.equal(one("PageHeader").menu[0].href, `${LIST}?view=history`);
});

test("dates are the panel's", () => {
  assert.match(
    open("Notifications/Index", `${LIST}?view=history`, sent),
    /date:2026-10-19T14:30:00Z/,
  );
});

test("required fields are marked, and changing the event isn't red", () => {
  const given = {
    id: null,
    rule: rule("a.one", "First"),
    events: list.events,
    operators: {},
    roles: [],
    can: {},
  };
  open("Notifications/Edit", `${LIST}/create`, given);
  assert.deepEqual(
    all("Input").map(({ props }) => [props.id, props["aria-required"]]),
    [
      ["sn-name", true],
      ["sn-en-subject", true],
      ["sn-en-preheader", undefined],
      ["sn-en-heading", true],
    ],
  );
  const stars = () =>
    seen.filter((node) => node.props.className === "sn-required").length;
  // The event, the four texts, and who gets it: the only choice there is.
  assert.equal(stars(), 6);
  one("Select").onValueChange("a.two");
  assert.deepEqual(calls.asked[0][2], { label: "Change event" });

  // A role or an address will do as well.
  assert.match(
    open("Notifications/Edit", `${LIST}/create`, {
      ...given,
      can: { route: true },
    }),
    /at least one of these/,
  );
  assert.equal(stars(), 5);
});

test("the email toolbar omits unsupported tools regardless of panel language", () => {
  open("Notifications/Edit", `${LIST}/create`, {
    id: null,
    rule: rule("a.one", "First"),
    events: list.events,
    operators: {},
    roles: [],
    can: {},
  });
  const editor = one("RichTextEditor");
  assert.equal(editor.images, false);
  assert.deepEqual(editor.hideTools, ["link", "divider"]);
});

test("each row menu has a decorative Lucide ellipsis", () => {
  open("Notifications/Index", LIST, list);
  assert.equal(all("circle").length, 3 * rows());
  for (const { props } of all("svg")) {
    assert.equal(props["aria-hidden"], "true");
    assert.equal(props.stroke, "currentColor");
  }
});
