import type { LucideIcon } from 'lucide-react';

import { Card, CardContent } from '@/Components/ui/card';

export default function StatCard({
    label,
    value,
    icon: Icon,
    hint,
    compact = false,
}: {
    label: string;
    value: string | number;
    icon: LucideIcon;
    hint?: string;
    /** Vertical, three-up layout for narrow dashboard rows. */
    compact?: boolean;
}) {
    if (compact) {
        return (
            <Card className="rounded-2xl border-0 shadow-sm">
                <CardContent className="flex flex-col items-center gap-1 px-2 py-3 text-center">
                    <Icon className="size-4 text-muted-foreground" aria-hidden="true" />
                    <p className="text-xl font-bold leading-none text-foreground">{value}</p>
                    <p className="text-[10px] font-medium leading-tight text-muted-foreground">
                        {label}
                    </p>
                </CardContent>
            </Card>
        );
    }

    return (
        <Card className="rounded-2xl border-0 shadow-sm">
            <CardContent className="flex items-center gap-3 py-4">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground">
                    <Icon className="size-5" />
                </span>
                <div className="min-w-0">
                    <p className="truncate text-xs text-muted-foreground">{label}</p>
                    <p className="truncate text-xl font-bold text-foreground">{value}</p>
                    {hint && <p className="truncate text-[11px] text-muted-foreground">{hint}</p>}
                </div>
            </CardContent>
        </Card>
    );
}