import { usePage } from "@inertiajs/react";
import {
  Avatar,
  AvatarFallback,
  AvatarImage,
} from "@/components/shadcn/ui/avatar";
import { useInitials } from "@/hooks/use-initials";
import type { SharedData, User } from "@/types";

export function UserInfo({
  user,
  showEmail = false,
  showRole = false,
}: {
  user: User;
  showEmail?: boolean;
  showRole?: boolean;
}) {
  const getInitials = useInitials();
  const { auth } = usePage<SharedData>().props;
  const role = auth.roles?.[0];

  return (
    <>
      <Avatar className="h-8 w-8 overflow-hidden rounded-full">
        <AvatarImage alt={user.name} src={user.avatar} />
        <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
          {getInitials(user.name)}
        </AvatarFallback>
      </Avatar>
      <div className="grid flex-1 text-start text-sm leading-tight">
        <span className="truncate font-medium">{user.name}</span>
        {showEmail && (
          <span className="text-muted-foreground truncate text-xs">
            {user.email}
          </span>
        )}
        {showRole && role && (
          <span className="text-muted-foreground mt-1 truncate text-xs font-medium tracking-wide">
            Role: {role}
          </span>
        )}
      </div>
    </>
  );
}
