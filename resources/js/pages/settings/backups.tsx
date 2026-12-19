import { Head, router, usePage } from "@inertiajs/react";
import {
  Database,
  Download,
  HardDrive,
  Play,
  ShieldCheck,
  Trash2,
} from "lucide-react";
import { useCallback, useState } from "react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "@/components/shadcn/ui/alert-dialog";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import HeadingSmall from "@/components/shell/heading-small";
import { XStatCard } from "@/components/x/dashboard/x-stat-card";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTimePicker } from "@/components/x/form/components/x-form-time-picker";
import { useXField } from "@/components/x/form/use-x-field";
import { XForm } from "@/components/x/form/x-form";
import { UserChannelListener } from "@/components/x/realtime/user-channel-listener";
import { XDeferred } from "@/components/x/x-deferred";
import {
  destroy as backupsDestroy,
  download as backupsDownload,
  run as backupsRun,
} from "@/generated/routes/backups";
import { update as scheduleUpdate } from "@/generated/routes/backups/schedule";
import { useAbility } from "@/hooks/use-ability";
import { formatDateTime } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";
import { toast } from "@/lib/toast";

type ScheduleValues = {
  enabled: boolean;
  frequency: string;
  time: string;
  day_of_week: number | null;
  day_of_month: number | null;
  keep_days: number;
};

type BackupItem = { path: string; size: number; date: string };

type BackupHealth = {
  count: number;
  healthy: boolean;
  newest_at: string | null;
  total_size: number;
};

type BackupsPayload = { items: BackupItem[]; health: BackupHealth };

type BackupsPageProps = {
  schedule: ScheduleValues;
  backups?: BackupsPayload;
};

type BackupStatusPayload = {
  status: "running" | "success" | "failed";
  message: string;
};

const FREQUENCY_OPTIONS = [
  { label: "Daily", value: "daily" },
  { label: "Weekly", value: "weekly" },
  { label: "Monthly", value: "monthly" },
];

const WEEKDAY_OPTIONS = [
  { label: "Sunday", value: 0 },
  { label: "Monday", value: 1 },
  { label: "Tuesday", value: 2 },
  { label: "Wednesday", value: 3 },
  { label: "Thursday", value: 4 },
  { label: "Friday", value: 5 },
  { label: "Saturday", value: 6 },
];

const KILOBYTE = 1024;
const SIZE_UNITS = ["B", "KB", "MB", "GB", "TB"];

function formatBytes(bytes: number): string {
  if (bytes <= 0) {
    return "0 B";
  }

  const exponent = Math.min(
    Math.floor(Math.log(bytes) / Math.log(KILOBYTE)),
    SIZE_UNITS.length - 1
  );
  const value = bytes / KILOBYTE ** exponent;

  return `${value.toFixed(exponent === 0 ? 0 : 1)} ${SIZE_UNITS[exponent]}`;
}

/**
 * Frequency-dependent fields. Reads the live `frequency` value from the form so
 * the weekday / day-of-month input only shows for the relevant cadence.
 */
function ScheduleFields() {
  const { value: frequency } = useXField<string>("frequency");

  return (
    <>
      <XFormDropdown
        label="Frequency"
        name="frequency"
        options={FREQUENCY_OPTIONS}
        placeholder="Select a frequency"
        required
      />
      <XFormTimePicker
        label="Time (24h, UTC)"
        name="time"
        placeholder="02:00"
        required
      />

      {frequency === "weekly" && (
        <XFormDropdown
          label="Day of week"
          name="day_of_week"
          options={WEEKDAY_OPTIONS}
          placeholder="Select a day"
        />
      )}

      {frequency === "monthly" && (
        <XFormInput
          label="Day of month (1–28)"
          name="day_of_month"
          placeholder="1"
          type="number"
        />
      )}

      <XFormInput
        label="Keep backups for"
        name="keep_days"
        placeholder="30"
        required
        suffix="days"
        type="number"
      />
    </>
  );
}

function BackupsList() {
  const { backups } = usePage<BackupsPageProps>().props;
  const { canDelete } = useAbility(Entity.Backups);
  const items = backups?.items ?? [];

  if (items.length === 0) {
    return (
      <p className="text-muted-foreground py-6 text-center text-sm">
        No backups yet. Run one above or wait for the schedule.
      </p>
    );
  }

  return (
    <div className="overflow-x-auto">
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead>Backup</TableHead>
            <TableHead>Date</TableHead>
            <TableHead>Size</TableHead>
            <TableHead className="text-end">Actions</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {items.map((backup) => (
            <TableRow key={backup.path}>
              <TableCell className="max-w-48 truncate font-medium">
                {backup.path.split("/").pop()}
              </TableCell>
              <TableCell className="text-muted-foreground whitespace-nowrap">
                {formatDateTime(backup.date)}
              </TableCell>
              <TableCell className="text-muted-foreground whitespace-nowrap">
                {formatBytes(backup.size)}
              </TableCell>
              <TableCell>
                <div className="flex justify-end gap-1">
                  <Button
                    nativeButton={false}
                    render={
                      <a
                        href={backupsDownload.url({
                          query: { path: backup.path },
                        })}
                      >
                        <Download className="h-4 w-4" />
                      </a>
                    }
                    size="icon"
                    variant="ghost"
                  />

                  {canDelete && (
                    <AlertDialog>
                      <AlertDialogTrigger
                        render={
                          <Button size="icon" variant="ghost">
                            <Trash2 className="text-destructive h-4 w-4" />
                          </Button>
                        }
                      />
                      <AlertDialogContent>
                        <AlertDialogHeader>
                          <AlertDialogTitle>
                            Delete this backup?
                          </AlertDialogTitle>
                          <AlertDialogDescription>
                            This permanently removes the archive. This action
                            cannot be undone.
                          </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                          <AlertDialogCancel>Cancel</AlertDialogCancel>
                          <AlertDialogAction
                            onClick={() =>
                              router.delete(backupsDestroy.url(), {
                                data: { path: backup.path },
                                preserveScroll: true,
                              })
                            }
                          >
                            Delete
                          </AlertDialogAction>
                        </AlertDialogFooter>
                      </AlertDialogContent>
                    </AlertDialog>
                  )}
                </div>
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  );
}

function BackupsHealth() {
  const { backups } = usePage<BackupsPageProps>().props;
  const health = backups?.health;

  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 lg:grid-cols-1">
      <XStatCard
        description={health?.healthy ? "Backups present" : "No backups yet"}
        icon={<ShieldCheck className="h-4 w-4" />}
        label="Status"
        value={health?.healthy ? "Healthy" : "Empty"}
      />
      <XStatCard
        description="Total archives"
        icon={<Database className="h-4 w-4" />}
        label="Backups"
        value={health?.count ?? 0}
      />
      <XStatCard
        description="On the backup disk"
        icon={<HardDrive className="h-4 w-4" />}
        label="Storage used"
        value={formatBytes(health?.total_size ?? 0)}
      />
    </div>
  );
}

export default function Backups({ schedule }: BackupsPageProps) {
  const { canCreate, canUpdate } = useAbility(Entity.Backups);
  const [running, setRunning] = useState(false);

  // Realtime backup progress on the authenticated user's private channel.
  const handleBackupStatus = useCallback((event: BackupStatusPayload) => {
    if (event.status === "running") {
      setRunning(true);
      toast.info(event.message);
      return;
    }

    setRunning(false);
    toast[event.status === "success" ? "success" : "error"](event.message);
    router.reload({ only: ["backups"] });
  }, []);

  const runBackup = () => {
    setRunning(true);
    router.post(
      backupsRun.url(),
      {},
      {
        onError: () => setRunning(false),
        preserveScroll: true,
      }
    );
  };

  const healthFallback = (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 lg:grid-cols-1">
      <Skeleton className="h-24" />
      <Skeleton className="h-24" />
      <Skeleton className="h-24" />
    </div>
  );

  return (
    <>
      <Head title="Backups" />

      <UserChannelListener<BackupStatusPayload>
        event=".BackupStatusUpdated"
        onEvent={handleBackupStatus}
      />

      <div className="space-y-6">
        <HeadingSmall
          description="Create, schedule, download, and manage application backups."
          title="Backups"
        />

        <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[3fr_7fr]">
          {/* Left (30%): health stats + schedule form */}
          <div className="space-y-6">
            <XDeferred data="backups" fallback={healthFallback}>
              <BackupsHealth />
            </XDeferred>

            {canUpdate && (
              <XForm<ScheduleValues>
                action={scheduleUpdate.url()}
                className="md:grid-cols-1"
                defaultValues={schedule}
                description="Runs automatically via the task scheduler."
                method="put"
                submitLabel="Save schedule"
                title="Backup schedule"
              >
                <XFormSwitch label="Enable scheduled backups" name="enabled" />
                <ScheduleFields />
              </XForm>
            )}
          </div>

          {/* Right (70%): stored backups table */}
          <Card className="shadow-none">
            <CardHeader className="flex-row items-center justify-between gap-4 border-b">
              <div>
                <CardTitle>Backups</CardTitle>
                <CardDescription>
                  Stored archives on the backup disk.
                </CardDescription>
              </div>
              {canCreate && (
                <Button disabled={running} onClick={runBackup}>
                  <Play className="h-4 w-4" />
                  {running ? "Running…" : "Run backup now"}
                </Button>
              )}
            </CardHeader>
            <CardContent>
              <XDeferred
                data="backups"
                fallback={<Skeleton className="h-40 w-full" />}
              >
                <BackupsList />
              </XDeferred>
            </CardContent>
          </Card>
        </div>
      </div>
    </>
  );
}
