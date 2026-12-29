// What the pages share: the panel's own React, components and words (window.Sunrice), so nothing is bundled twice.
const { modules, t, adminUrl } = window.Sunrice;
export { t, adminUrl };
export const ui = modules["@imajiner/admin-sdk/ui"];
export const { Head, Link, router, useForm, usePage } =
  modules["@inertiajs/react"];
const React = modules.react;
export default React;

const {
  Button,
  Card,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Label,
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
  dots: "M12 12h.01M19 12h.01M5 12h.01",
  trash:
    "M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2",
  copy: "M10 8h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2ZM4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2",
  send: "m22 2-7 20-4-9-9-4ZM22 2 11 13",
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
    strokeWidth={name === "dots" ? 3 : 2}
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

/** The panel's confirm dialog, as the CMS's pages have it: confirm(message, onConfirm, label). */
export function useConfirm() {
  const [asked, ask] = React.useState(null);
  const close = () => ask(null);
  return [
    (message, onConfirm, label) => ask({ message, onConfirm, label }),
    <Dialog open={asked !== null} onOpenChange={(open) => !open && close()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("Are you sure?")}</DialogTitle>
          <DialogDescription>{asked?.message}</DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={close}>
            {t("Cancel")}
          </Button>
          <Button
            type="button"
            variant="destructive"
            onClick={() => {
              close();
              asked.onConfirm();
            }}
          >
            {asked?.label}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>,
  ];
}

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

/** A labelled control with its hint and error; children(aria) gets what ties them together. */
export function Field({ id, label, action, hint, error, children }) {
  const about = [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean);
  return (
    <div className="sn-field">
      <div className="sn-label">
        <Label id={`${id}-label`} htmlFor={id}>
          {label}
        </Label>
        {action}
      </div>
      {children({
        id,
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
 */
export const List = ({ columns, rows, total, empty }) => (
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
              <div className="sn-empty">{empty}</div>
            </TableCell>
          </TableRow>
        )}
      </TableBody>
    </Table>
    {rows.length > 0 && (
      <div className="sn-foot">
        {t(":from–:to of :total", { from: 1, to: rows.length, total })}
      </div>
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
