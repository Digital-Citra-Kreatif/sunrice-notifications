// What the pages share: the panel's own React, components and words (window.Sunrice), so nothing is bundled twice.
const { modules, t, adminUrl } = window.Sunrice;
export { t, adminUrl };
export const ui = modules["@imajiner/admin-sdk/ui"];
export const { Head, Link, router, useForm, usePage } =
  modules["@inertiajs/react"];
const React = modules.react;
export default React;

const {
  Card,
  Label,
  ListFooter,
  NothingMatches,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} = ui;

export const home = () => adminUrl("email-notifications");
export const editUrl = (key) => `${home()}/${encodeURIComponent(key)}/edit`;
export const copyUrl = (key) =>
  `${home()}/create?copy=${encodeURIComponent(key)}`;

/*! Static icons from lucide-react 1.59.0
ISC License

Copyright (c) 2026 Lucide Icons and Contributors

Permission to use, copy, modify, and/or distribute this software for any
purpose with or without fee is hereby granted, provided that the above
copyright notice and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES
WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF
MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR
ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES
WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN
ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF
OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.

---

Feather icons (including Plus, X, MoreHorizontal and Trash2)

The MIT License (MIT)

Copyright (c) 2013-present Cole Bemis

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
*/
const icons = {
  plus: (
    <>
      <path d="M5 12h14" />
      <path d="M12 5v14" />
    </>
  ),
  x: (
    <>
      <path d="M18 6 6 18" />
      <path d="m6 6 12 12" />
    </>
  ),
  dots: (
    <>
      <circle cx="12" cy="12" r="1" />
      <circle cx="19" cy="12" r="1" />
      <circle cx="5" cy="12" r="1" />
    </>
  ),
  trash: (
    <>
      <path d="M10 11v6" />
      <path d="M14 11v6" />
      <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />
      <path d="M3 6h18" />
      <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
    </>
  ),
  copy: (
    <>
      <rect width="14" height="14" x="8" y="8" rx="2" ry="2" />
      <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />
    </>
  ),
  send: (
    <>
      <path d="M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z" />
      <path d="m21.854 2.147-10.94 10.939" />
    </>
  ),
  history: (
    <>
      <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
      <path d="M3 3v5h5" />
      <path d="M12 7v5l4 2" />
    </>
  ),
};

export const Icon = ({ name }) => (
  <svg
    viewBox="0 0 24 24"
    width="24"
    height="24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinecap="round"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    {icons[name]}
  </svg>
);

/** Signed in as someone else: the server refuses every change, so the page doesn't offer any. */
export const useReadOnly = () => Boolean(usePage().props.impersonation);
export const ReadOnlyNote = () => (
  <p role="status" className="sn-note">
    {t(
      "You’re signed in as someone else, so you can look but not change anything here.",
    )}
  </p>
);

/**
 * A list's search and filters, kept in the address: a reload, Back and a copied link show the same rows.
 * keep({ name: value }) changes them, and an empty value leaves the address.
 */
export function useFilters(...names) {
  const [path, query] = usePage().url.split("?");
  const now = new URLSearchParams(query);
  const filters = names.map((name) => now.get(name) ?? "");
  const keep = (changes) => {
    for (const [name, value] of Object.entries(changes))
      value ? now.set(name, value) : now.delete(name);
    router.replace({
      url: now.size ? `${path}?${now}` : path,
      preserveState: true,
      preserveScroll: true,
    });
  };
  const clear = () =>
    keep(Object.fromEntries(names.map((name) => [name, ""])));
  return [filters, keep, clear];
}

// Back and Forward show a page as it was left. A list then asks for what is there now.
let back = false;
window.addEventListener("popstate", () => (back = true));
router.on("start", () => (back = false));
export const useFresh = () =>
  React.useEffect(() => {
    if (back) router.reload();
  }, []);

/** options: [{ value, label }], values as strings. */
export const Choose = ({
  id,
  value,
  onChange,
  options,
  placeholder,
  className,
  disabled,
  ...aria
}) => (
  <Select value={value} onValueChange={onChange} disabled={disabled}>
    <SelectTrigger id={id} className={className ?? "sn-wide"} {...aria}>
      <SelectValue placeholder={placeholder} />
    </SelectTrigger>
    <SelectContent>
      {options.map((o) => (
        <SelectItem key={o.value} value={o.value}>
          {o.label}
        </SelectItem>
      ))}
    </SelectContent>
  </Select>
);

/** Up to this many rows are quicker to read than to search. */
export const FEW = 5;

const ALL = "__all";
export const Filter = ({ label, value, onChange, options }) => (
  <Choose
    className="sn-filter"
    aria-label={label}
    value={value || ALL}
    onChange={(v) => onChange(v === ALL ? "" : v)}
    options={[
      { value: ALL, label: t(":filter: all", { filter: label }) },
      ...options,
    ]}
  />
);

export const FieldError = ({ id, message }) =>
  message ? (
    <p id={id} role="alert" className="sn-error">
      {message}
    </p>
  ) : null;

export const Required = () => (
  <span className="sn-required" aria-hidden="true">
    *
  </span>
);

/** A labelled control with its hint and error; children(aria) gets what ties them together. */
export function Field({
  id,
  label,
  required,
  action,
  hint,
  error,
  children,
}) {
  const about = [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean);
  return (
    <div className="sn-field">
      <div className="sn-label">
        <Label id={`${id}-label`} htmlFor={id}>
          {label}
          {required && <Required />}
        </Label>
        {action}
      </div>
      {children({
        id,
        "aria-required": required || undefined,
        "aria-invalid": error ? true : undefined,
        "aria-describedby": about.join(" ") || undefined,
      })}
      {hint && (
        <p id={`${id}-hint`} className="sn-hint">
          {hint}
        </p>
      )}
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}

/**
 * The panel's list table (Resources/Index): stacked rows on a phone through data-col and data-label.
 * columns: [{ key, label, cell(row), actions? }], the first one the row's title.
 * onClear: given when a search or filter is on.
 */
export const List = ({ columns, rows, empty, onClear }) => (
  <Card className="sn-table">
    <Table className="sunrice-resource-table" role="table">
      <TableHeader role="rowgroup">
        <TableRow role="row">
          {columns.map((c) => (
            <TableHead
              key={c.key}
              role="columnheader"
              data-col={c.actions ? "actions" : "plain"}
            >
              {c.actions ? <span className="sn-sr">{c.label}</span> : c.label}
            </TableHead>
          ))}
        </TableRow>
      </TableHeader>
      <TableBody role="rowgroup">
        {rows.map((row, i) => (
          <TableRow
            key={row.id}
            role="row"
            className="sunrice-row-in"
            style={{ "--i": i }}
          >
            {columns.map((c, at) => (
              <TableCell
                key={c.key}
                role="cell"
                data-col={c.actions ? "actions" : at ? "field" : "title"}
                data-label={at && !c.actions ? c.label : undefined}
              >
                <div className="sn-cell">{c.cell(row)}</div>
              </TableCell>
            ))}
          </TableRow>
        ))}
        {rows.length === 0 && (
          <TableRow role="row">
            <TableCell role="cell" data-col="empty" colSpan={columns.length}>
              <div className="sn-empty">
                {onClear ? <NothingMatches onClear={onClear} /> : empty}
              </div>
            </TableCell>
          </TableRow>
        )}
      </TableBody>
    </Table>
    {rows.length > 0 && (
      <ListFooter
        from={1}
        to={rows.length}
        total={rows.length}
        page={1}
        pages={1}
        prevUrl={null}
        nextUrl={null}
      />
    )}
  </Card>
);

/** A role's name as the panel's lists show it: "super-admin" as "Super admin". */
export const roleLabel = (role) => {
  const words = role.replace(/[-_]+/g, " ");
  return t(words.charAt(0).toUpperCase() + words.slice(1));
};

const OPERATORS = {
  "=": "is",
  "!=": "is not",
  contains: "contains",
  ">": "is more than",
  "<": "is less than",
  ">=": "is at least",
  "<=": "is at most",
};
export const operatorLabel = (op) => t(OPERATORS[op] ?? op);

/** A condition's value in words: the choice's name, Yes or No, else as typed. */
export function valueLabel(event, { field, value }) {
  if (typeof value === "boolean") return value ? t("Yes") : t("No");
  return (
    event.choices[field]?.find((c) => c.value === value)?.label ?? String(value)
  );
}
