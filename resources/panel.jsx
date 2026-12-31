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

/** The panel's icons (Lucide) aren't shared with plugins: the few used here. */
const PATHS = {
  plus: "M5 12h14M12 5v14",
  x: "M18 6 6 18M6 6l12 12",
  dots: "M13 12a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM20 12a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM6 12a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z",
  trash:
    "M10 11v6M14 11v6M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2",
  copy: "M10 8h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2ZM4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2",
  send: "M10.03 15.76a3 3 0 0 0-1.8-1.8l-5.71-2.08a1 1 0 0 1 .1-1.8l17-7a1 1 0 0 1 1.3 1.3l-7 17a1 1 0 0 1-1.86-.04zM20.7 3.3 9.34 14.66",
  history:
    "M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2",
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
    <path d={PATHS[name]} />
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
