import { useI18n } from '@/lib/i18n';
import type { AttendanceSummary } from '@/lib/attendance';
import { cn } from '@/lib/utils';

/**
 * The attendance status pill used by parent and teacher surfaces.
 *
 * Keeping the label/colour mapping in one component means the dashboard, the
 * attendance register and future summaries cannot drift apart.
 */
export default function AttendanceStatusChip({
    attendance,
    className,
}: {
    attendance?: AttendanceSummary | null;
    className?: string;
}) {
    const { t } = useI18n();

    const status = attendance?.status ?? 'none';
    const { arrived_at, departed_at, temperature, absence_type } = attendance ?? {};
    const elevated =
        temperature !== null &&
        temperature !== undefined &&
        parseFloat(temperature) >= 37.5;

    const chip =
        status === 'school'
            ? {
                  label: `${t('at_school')}${arrived_at ? ` · ${arrived_at}` : ''}${
                      temperature ? ` · ${temperature}°C` : ''
                  }`,
                  className: elevated
                      ? 'bg-amber-100 text-amber-700'
                      : 'bg-sky-100 text-sky-700',
              }
            : status === 'home'
              ? {
                    label: `${t('back_home')}${departed_at ? ` · ${departed_at}` : ''}`,
                    className: 'bg-emerald-100 text-emerald-700',
                }
              : status === 'absent'
                ? {
                      label: `${t('absent')}${
                          absence_type ? ` · ${t(`absence.${absence_type}`)}` : ''
                      }`,
                      className: 'bg-rose-100 text-rose-700',
                  }
                : { label: t('not_arrived'), className: 'bg-slate-100 text-slate-600' };

    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium',
                chip.className,
                className,
            )}
        >
            <span className="truncate">{chip.label}</span>
            {elevated && (
                <span className="shrink-0 rounded-full bg-amber-200 px-1.5 text-[9px] font-semibold text-amber-800">
                    {t('elevated')}
                </span>
            )}
        </span>
    );
}
