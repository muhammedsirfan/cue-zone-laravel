import { Head, router } from "@inertiajs/react";
import { Download } from "lucide-react";
import { useEffect } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import HeadingSmall from "@/components/shell/heading-small";
import { formatDateTime } from "@/lib/datetime";
import { useT } from "@/lib/i18n";

type ExportRow = {
  uuid: string;
  label: string;
  format: string;
  status: "queued" | "running" | "ready" | "failed";
  rows: number | null;
  expires_at: string | null;
  created_at: string | null;
  download_url: string | null;
};

type Props = { exports: ExportRow[]; open: boolean };

const POLL_MS = 5000;

export default function Exports({ exports, open }: Props) {
  const t = useT();

  // An export in flight changes state without any navigation, so look again
  // until none is left.
  useEffect(() => {
    if (!open) {
      return;
    }

    const timer = window.setInterval(
      () => router.reload({ only: ["exports", "open"] }),
      POLL_MS
    );

    return () => window.clearInterval(timer);
  }, [open]);

  const statusOf = (row: ExportRow) =>
    row.status === "ready" &&
    row.expires_at !== null &&
    new Date(row.expires_at).getTime() < Date.now()
      ? "expired"
      : row.status;

  const statusLabels = {
    expired: t("ui.exports.status.expired"),
    failed: t("ui.exports.status.failed"),
    queued: t("ui.exports.status.queued"),
    ready: t("ui.exports.status.ready"),
    running: t("ui.exports.status.running"),
  };

  return (
    <>
      <Head title={t("ui.exports.title")} />
      <HeadingSmall
        description={t("ui.exports.description")}
        title={t("ui.exports.title")}
      />

      {exports.length === 0 ? (
        <p className="text-muted-foreground text-sm">{t("ui.exports.empty")}</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t("ui.exports.columns.export")}</TableHead>
                <TableHead>{t("ui.exports.columns.status")}</TableHead>
                <TableHead>{t("ui.exports.columns.rows")}</TableHead>
                <TableHead>{t("ui.exports.columns.requested")}</TableHead>
                <TableHead>{t("ui.exports.columns.expires")}</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {exports.map((row) => {
                const status = statusOf(row);

                return (
                  <TableRow key={row.uuid}>
                    <TableCell className="font-medium">
                      {row.label}
                      <span className="text-muted-foreground ms-2 text-xs uppercase">
                        {row.format}
                      </span>
                    </TableCell>
                    <TableCell>
                      <Badge
                        variant={
                          status === "failed" ? "destructive" : "secondary"
                        }
                      >
                        {statusLabels[status]}
                      </Badge>
                    </TableCell>
                    <TableCell>{row.rows ?? "-"}</TableCell>
                    <TableCell>{formatDateTime(row.created_at)}</TableCell>
                    <TableCell>{formatDateTime(row.expires_at)}</TableCell>
                    <TableCell className="text-end">
                      {row.download_url ? (
                        <Button
                          nativeButton={false}
                          render={<a href={row.download_url} />}
                          size="sm"
                          variant="outline"
                        >
                          <Download className="size-4" />
                          {t("ui.exports.download")}
                        </Button>
                      ) : null}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}
    </>
  );
}
