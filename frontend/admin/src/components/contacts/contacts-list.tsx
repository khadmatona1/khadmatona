"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { AtSign, Copy, Download, MessageCircle } from "lucide-react";
import { modal } from "@/lib/modal";
import { Button } from "@/components/ui/button";
import { Select } from "@/components/ui/select";
import { Pagination } from "@/components/ui/pagination";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeaderCell,
  TableRow,
} from "@/components/ui/table";
import { TableSkeleton } from "@/components/ui/table-skeleton";
import { EyeIcon, PencilIcon, TrashIcon } from "@/components/ui/action-icons";
import { ContactTypeBadge } from "@/components/contacts/type-badge";
import { ContactCreateContent } from "@/components/contacts/contact-create-content";
import { ContactEditContent } from "@/components/contacts/contact-edit-content";
import { ContactDetailContent } from "@/components/contacts/contact-detail-content";
import { ApiError } from "@/lib/api";
import { deleteContact, listAllContacts, listContacts } from "@/lib/contacts";
import {
  CLIENT_CONTACT_TYPES,
  CONTACT_TYPES,
  instagramLink,
  isPartnerType,
  whatsappLink,
  type Contact,
  type ContactCategory,
  type ContactType,
} from "@/types/contact";
import type { Pagination as PaginationData } from "@/types/property";

type Tab = "all" | "client" | "agency" | "broker" | "promoter" | "partner";

const TABS: Tab[] = ["all", "client", "partner", "agency", "broker", "promoter"];

function tabQuery(tab: Tab): { type?: ContactType; category?: ContactCategory } {
  if (tab === "client" || tab === "partner") return { category: tab };
  if (tab === "all") return {};
  return { type: tab };
}

function csvCell(value: string | null | undefined): string {
  const text = value ?? "";
  return /[",;\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

export function ContactsList({ title, subtitle }: { title: string; subtitle: string }) {
  const t = useTranslations("DashboardContacts");
  const contactType = useTranslations("ContactType");
  const [contacts, setContacts] = useState<Contact[]>([]);
  const [pagination, setPagination] = useState<PaginationData | null>(null);
  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [tab, setTab] = useState<Tab>("all");
  const [typeFilter, setTypeFilter] = useState<ContactType | "">("");
  const [cityInput, setCityInput] = useState("");
  const [city, setCity] = useState("");
  const [isExporting, setIsExporting] = useState(false);
  const isPartnerView = tab === "partner" || tab === "agency" || tab === "broker" || tab === "promoter";
  const [isLoading, setIsLoading] = useState(true);
  const [deletingId, setDeletingId] = useState<number | null>(null);

  useEffect(() => {
    let cancelled = false;

    async function run() {
      setIsLoading(true);

      try {
        const query = tabQuery(tab);
        const result = await listContacts({
          page,
          search,
          city: city || undefined,
          ...query,
          type: query.type ?? (typeFilter || undefined),
        });
        if (cancelled) return;
        setContacts(result.contacts);
        setPagination(result.pagination);
      } catch (caught) {
        if (cancelled) return;
        modal.error(caught instanceof ApiError ? caught.message : t("genericError"));
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    }

    run();

    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `t` is stable per locale render
  }, [page, search, typeFilter, tab, city]);

  function handleSearchSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
    setCity(cityInput.trim());
  }

  function handleTabChange(next: Tab) {
    setTab(next);
    setTypeFilter("");
    setPage(1);
  }

  async function fetchCurrentSelection(): Promise<Contact[]> {
    const query = tabQuery(tab);
    return listAllContacts({
      search,
      city: city || undefined,
      ...query,
      type: query.type ?? (typeFilter || undefined),
      sort: "name",
    });
  }

  async function handleExport() {
    setIsExporting(true);
    try {
      const all = await fetchCurrentSelection();
      const header = [
        t("type"),
        t("company"),
        t("name"),
        t("phone"),
        "WhatsApp",
        t("email"),
        "Instagram",
        t("city"),
      ];
      const rows = all.map((c) =>
        [
          contactType(c.type),
          c.company_name,
          c.name,
          c.phone,
          c.whatsapp,
          c.email,
          c.instagram,
          c.city,
        ]
          .map(csvCell)
          .join(";"),
      );
      // BOM so Excel opens accents/Arabic correctly; ";" = Excel FR separator.
      const blob = new Blob(["\uFEFF" + [header.map(csvCell).join(";"), ...rows].join("\r\n")], {
        type: "text/csv;charset=utf-8",
      });
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `contacts-${tab}${city ? `-${city}` : ""}.csv`;
      link.click();
      URL.revokeObjectURL(url);
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : t("genericError"));
    } finally {
      setIsExporting(false);
    }
  }

  async function handleCopyNumbers() {
    setIsExporting(true);
    try {
      const all = await fetchCurrentSelection();
      const numbers = Array.from(
        new Set(
          all
            .map((c) => whatsappLink(c.whatsapp || c.phone))
            .filter((link): link is string => link !== null)
            .map((link) => `+${link.replace("https://wa.me/", "")}`),
        ),
      );
      await navigator.clipboard.writeText(numbers.join("\n"));
      modal.success(t("numbersCopied", { count: numbers.length }));
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : t("genericError"));
    } finally {
      setIsExporting(false);
    }
  }

  function handleTypeFilterChange(value: string) {
    setTypeFilter(value as ContactType | "");
    setPage(1);
  }

  function handleCreate() {
    modal.custom({
      content: (
        <ContactCreateContent
          defaultType={
            tab === "agency" || tab === "broker" || tab === "promoter"
              ? tab
              : tab === "partner"
                ? "agency"
                : undefined
          }
          onCreated={(created) => setContacts((current) => [created, ...current])}
        />
      ),
    });
  }

  function handleContactUpdated(updated: Contact) {
    setContacts((current) => current.map((c) => (c.id === updated.id ? updated : c)));
  }

  function handleView(contact: Contact) {
    modal.custom({
      content: <ContactDetailContent id={contact.id} onUpdated={handleContactUpdated} />,
    });
  }

  function handleEdit(contact: Contact) {
    modal.custom({
      content: <ContactEditContent id={contact.id} onUpdated={handleContactUpdated} />,
    });
  }

  function handleDelete(contact: Contact) {
    modal.confirm({
      message: t("confirmDelete", { name: contact.name }),
      confirmLabel: t("delete"),
      cancelLabel: t("cancel"),
      onConfirm: async () => {
        setDeletingId(contact.id);
        try {
          await deleteContact(contact.id);
          setContacts((current) => current.filter((c) => c.id !== contact.id));
          modal.success(t("deleteSuccess"));
        } catch (caught) {
          modal.error(caught instanceof ApiError ? caught.message : t("deleteError"));
        } finally {
          setDeletingId(null);
        }
      },
    });
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div className="min-w-0">
          <h1 className="font-display text-2xl font-semibold text-text sm:text-3xl">{title}</h1>
          <p className="mt-1 text-sm text-text-muted">{subtitle}</p>
        </div>
        <div className="flex w-full flex-wrap gap-2 sm:w-auto">
          <Button variant="secondary" onClick={handleCopyNumbers} disabled={isExporting}>
            <Copy className="h-4 w-4" />
            {t("copyNumbers")}
          </Button>
          <Button variant="secondary" onClick={handleExport} disabled={isExporting}>
            <Download className="h-4 w-4" />
            {t("exportCsv")}
          </Button>
          <Button onClick={handleCreate}>
            {isPartnerView ? t("addPartner") : t("addContact")}
          </Button>
        </div>
      </div>

      <div className="flex gap-2 overflow-x-auto pb-1">
        {TABS.map((item) => (
          <button
            key={item}
            type="button"
            onClick={() => handleTabChange(item)}
            className={`shrink-0 rounded-full border px-4 py-1.5 text-sm font-medium transition-colors ${
              tab === item
                ? "border-gold-primary bg-gold-primary text-ink"
                : "border-border-strong bg-surface text-text-muted hover:border-gold-primary hover:text-text"
            }`}
          >
            {t(`tabs.${item}`)}
          </button>
        ))}
      </div>

      <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
        <form onSubmit={handleSearchSubmit} className="flex w-full max-w-sm items-center gap-2">
          <input
            type="search"
            value={searchInput}
            onChange={(event) => setSearchInput(event.target.value)}
            placeholder={t("searchPlaceholder")}
            className="w-full min-w-0 rounded-sm border-[1.5px] border-border-strong bg-surface px-3.5 py-2.5 text-[0.95rem] text-text focus-visible:border-gold-primary"
          />
          <input
            type="search"
            value={cityInput}
            onChange={(event) => setCityInput(event.target.value)}
            onBlur={() => {
              if (cityInput.trim() !== city) {
                setCity(cityInput.trim());
                setPage(1);
              }
            }}
            placeholder={t("cityPlaceholder")}
            className="w-36 min-w-0 rounded-sm border-[1.5px] border-border-strong bg-surface px-3.5 py-2.5 text-[0.95rem] text-text focus-visible:border-gold-primary"
          />
          <button type="submit" className="sr-only">
            {t("search")}
          </button>
        </form>
        {(tab === "all" || tab === "client") && (
        <div className="w-full sm:max-w-56">
          <Select
            label={t("type")}
            value={typeFilter}
            onChange={(event) => handleTypeFilterChange(event.target.value)}
          >
            <option value="">{t("allTypes")}</option>
            {(tab === "client" ? CLIENT_CONTACT_TYPES : CONTACT_TYPES).map((type) => (
              <option key={type} value={type}>
                {contactType(type)}
              </option>
            ))}
          </Select>
        </div>
        )}
      </div>

      {isLoading ? (
        <TableSkeleton rows={6} columns={isPartnerView ? 7 : 6} />
      ) : contacts.length === 0 ? (
        <div className="rounded-lg border border-dashed border-border-strong bg-surface-muted p-8 text-center sm:p-12">
          <h3 className="font-display text-xl font-semibold text-text">{t("noResultsTitle")}</h3>
          <p className="mt-2 text-sm text-text-muted">
            {search || typeFilter || city ? t("noResultsWithSearch") : t("noResultsEmpty")}
          </p>
        </div>
      ) : (
        <>
          <Table>
            <TableHead>
              <TableHeaderCell>{t("name")}</TableHeaderCell>
              <TableHeaderCell>{t("type")}</TableHeaderCell>
              {isPartnerView && <TableHeaderCell>{t("company")}</TableHeaderCell>}
              <TableHeaderCell>{t("phone")}</TableHeaderCell>
              <TableHeaderCell>{t("email")}</TableHeaderCell>
              <TableHeaderCell>{t("city")}</TableHeaderCell>
              <TableHeaderCell>{t("actions")}</TableHeaderCell>
            </TableHead>
            <TableBody>
              {contacts.map((contact) => (
                <TableRow key={contact.id}>
                  <TableCell label={t("name")} className="max-w-[200px] truncate font-semibold">
                    {!isPartnerView && contact.company_name ? `${contact.company_name} · ` : ""}
                    {contact.name}
                  </TableCell>
                  <TableCell label={t("type")}>
                    <ContactTypeBadge type={contact.type} />
                  </TableCell>
                  {isPartnerView && (
                    <TableCell label={t("company")} className="max-w-[200px] truncate">
                      {contact.company_name ?? "—"}
                    </TableCell>
                  )}
                  <TableCell label={t("phone")}>
                    <bdi dir="ltr">{contact.phone ?? contact.whatsapp ?? "—"}</bdi>
                  </TableCell>
                  <TableCell label={t("email")} className="max-w-[220px] truncate">
                    <bdi dir="ltr">{contact.email ?? "—"}</bdi>
                  </TableCell>
                  <TableCell label={t("city")}>{contact.city ?? "—"}</TableCell>
                  <TableCell>
                    <div className="flex justify-start gap-1">
                      {whatsappLink(contact.whatsapp || contact.phone) && (
                        <a
                          href={whatsappLink(contact.whatsapp || contact.phone) ?? undefined}
                          target="_blank"
                          rel="noopener noreferrer"
                          title="WhatsApp"
                          aria-label="WhatsApp"
                          className="rounded-md p-2 text-text-muted hover:bg-surface-muted hover:text-[#25D366]"
                        >
                          <MessageCircle className="h-4 w-4" />
                        </a>
                      )}
                      {isPartnerType(contact.type) && instagramLink(contact.instagram) && (
                        <a
                          href={instagramLink(contact.instagram) ?? undefined}
                          target="_blank"
                          rel="noopener noreferrer"
                          title="Instagram"
                          aria-label="Instagram"
                          className="rounded-md p-2 text-text-muted hover:bg-surface-muted hover:text-[#E1306C]"
                        >
                          <AtSign className="h-4 w-4" />
                        </a>
                      )}
                      <button
                        type="button"
                        onClick={() => handleView(contact)}
                        title={t("view")}
                        aria-label={t("view")}
                        className="rounded-md p-2 text-text-muted hover:bg-surface-muted hover:text-gold-primary"
                      >
                        <EyeIcon />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleEdit(contact)}
                        title={t("edit")}
                        aria-label={t("edit")}
                        className="rounded-md p-2 text-text-muted hover:bg-surface-muted hover:text-gold-primary"
                      >
                        <PencilIcon />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDelete(contact)}
                        disabled={deletingId === contact.id}
                        title={deletingId === contact.id ? t("deleting") : t("delete")}
                        aria-label={deletingId === contact.id ? t("deleting") : t("delete")}
                        className="rounded-md p-2 text-text-muted hover:bg-error/10 hover:text-error disabled:opacity-50"
                      >
                        <TrashIcon />
                      </button>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          {pagination && <Pagination pagination={pagination} onPageChange={setPage} />}
        </>
      )}
    </div>
  );
}
