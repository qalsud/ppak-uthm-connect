import { LogIn, LogOut, UserMinus } from 'lucide-react';
import { useState } from 'react';

import AbsentDialog from '@/Components/absent-dialog';
import AttendanceStatusChip from '@/Components/attendance-status-chip';
import CheckInDialog from '@/Components/check-in-dialog';
import CheckoutDialog, { type Collector } from '@/Components/checkout-dialog';
import PhotoThumb from '@/Components/photo-thumb';
import { Button } from '@/Components/ui/button';
import { localDate } from '@/lib/date';
import type { AttendanceSummary } from '@/lib/attendance';
import { useI18n } from '@/lib/i18n';

export type { AttendanceSummary } from '@/lib/attendance';

const empty: AttendanceSummary = {
    status: 'none',
    arrived_at: null,
    departed_at: null,
    temperature: null,
    health_note: null,
    absence_type: null,
    absence_reason: null,
    absence_note: null,
    collected_by: null,
    collector_override: null,
    photo: null,
    note: null,
    photo_override: false,
};

export default function AttendanceActions({
    studentId,
    studentName,
    attendance = empty,
    role,
    date,
    showChip = true,
    collectors = [],
    isAdmin = false,
    contextual = false,
}: {
    studentId: number;
    studentName?: string;
    attendance?: AttendanceSummary;
    role: 'parent' | 'teacher';
    /** Register date (teachers only). Defaults to today server-side. */
    date?: string;
    /** Render the status chip (set false when the caller shows its own). */
    showChip?: boolean;
    /** Adults authorised to collect this child (teachers only). */
    collectors?: Collector[];
    /** Admin acting on a teacher screen (Phase A). */
    isAdmin?: boolean;
    /**
     * Show only the actions that make sense for the current attendance state
     * (used by compact dashboards). The full attendance register keeps every
     * action visible with disabled states.
     */
    contextual?: boolean;
}) {
    const { t } = useI18n();
    const [checkInOpen, setCheckInOpen] = useState(false);
    const [checkoutOpen, setCheckoutOpen] = useState(false);
    const [absentOpen, setAbsentOpen] = useState(false);

    // Parents are read-only: attendance is marked by teachers.
    const readOnly = role === 'parent';
    const {
        status,
        health_note,
        absence_reason,
        absence_note,
        photo,
        note,
        photo_override,
        collected_by,
        collector_override,
    } = attendance;

    const future = !!date && date > localDate();
    const futureBlocked = future && status !== 'absent';

    const chip = <AttendanceStatusChip attendance={attendance} />;

    return (
        <div className="space-y-2">
            {showChip && chip}

            {health_note && <p className="text-[11px] text-muted-foreground">{health_note}</p>}

            {collected_by && (
                <p className="text-[11px] text-muted-foreground">
                    {t('collected_by')}: <span className="font-medium">{collected_by}</span>
                    {collector_override ? ` · ${t('collector_override_short')}` : ''}
                </p>
            )}

            {status === 'absent' && (absence_note || absence_reason) && (
                <p className="text-[11px] text-muted-foreground">{absence_note || absence_reason}</p>
            )}

            {/* Checkout proof */}
            {(photo || note || photo_override) && (
                <div className="flex items-center gap-2">
                    {photo && <PhotoThumb photo={photo} />}
                    <div className="min-w-0">
                        {note && <p className="truncate text-[11px] text-muted-foreground">{note}</p>}
                        {photo_override && (
                            <p className="text-[11px] text-amber-700">{t('photo_override')}</p>
                        )}
                    </div>
                </div>
            )}

            {readOnly ? (
                <p className="text-[11px] text-muted-foreground">
                    {status === 'none' ? t('no_update_yet') : t('updated_by_teacher')}
                </p>
            ) : contextual ? (
                futureBlocked || status === 'none' || status === 'school' ? (
                    <div className="mt-2">
                        {futureBlocked ? (
                            <p className="text-[11px] text-muted-foreground">
                                {t('future_view_only')}
                            </p>
                        ) : status === 'none' ? (
                            <div className="grid grid-cols-2 gap-2">
                                <Button
                                    type="button"
                                    className="h-10 gap-1.5 rounded-lg text-xs"
                                    onClick={() => setCheckInOpen(true)}
                                >
                                    <LogIn className="size-4" />
                                    {t('mark_arrived')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-10 gap-1.5 rounded-lg text-xs text-destructive"
                                    onClick={() => setAbsentOpen(true)}
                                >
                                    <UserMinus className="size-4" />
                                    {t('mark_absent')}
                                </Button>
                            </div>
                        ) : (
                            <Button
                                type="button"
                                className="h-10 w-full gap-1.5 rounded-lg text-xs"
                                onClick={() => setCheckoutOpen(true)}
                            >
                                <LogOut className="size-4" />
                                {t('mark_picked_up')}
                            </Button>
                        )}
                    </div>
                ) : null
            ) : (
                <div className="space-y-2">
                    <div className="grid grid-cols-2 gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            className="h-10 gap-1.5 rounded-xl text-xs"
                            disabled={futureBlocked || status === 'school'}
                            onClick={() => setCheckInOpen(true)}
                        >
                            <LogIn className="size-4" />
                            {t('at_school')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-10 gap-1.5 rounded-xl text-xs"
                            disabled={futureBlocked || status === 'home' || status === 'absent'}
                            onClick={() => setCheckoutOpen(true)}
                        >
                            <LogOut className="size-4" />
                            {t('back_home')}
                        </Button>
                    </div>
                    {status === 'none' && !futureBlocked && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-10 w-full gap-1.5 rounded-xl text-xs text-destructive"
                            onClick={() => setAbsentOpen(true)}
                        >
                            <UserMinus className="size-4" />
                            {t('mark_absent')}
                        </Button>
                    )}
                    {futureBlocked && (
                        <p className="text-[11px] text-muted-foreground">{t('future_view_only')}</p>
                    )}
                </div>
            )}

            {!readOnly && (
                <>
                    <CheckInDialog
                        studentId={studentId}
                        studentName={studentName ?? ''}
                        date={date}
                        isAdmin={isAdmin}
                        open={checkInOpen}
                        onOpenChange={setCheckInOpen}
                    />
                    <CheckoutDialog
                        studentId={studentId}
                        studentName={studentName ?? ''}
                        date={date}
                        collectors={collectors}
                        isAdmin={isAdmin}
                        open={checkoutOpen}
                        onOpenChange={setCheckoutOpen}
                    />
                    <AbsentDialog
                        studentId={studentId}
                        studentName={studentName ?? ''}
                        date={date}
                        isAdmin={isAdmin}
                        open={absentOpen}
                        onOpenChange={setAbsentOpen}
                    />
                </>
            )}
        </div>
    );
}
