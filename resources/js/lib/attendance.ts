import type { PhotoInfo } from '@/lib/photo';

/** The shape returned by `Attendance::summary()` / `Attendance::emptySummary()`. */
export type AttendanceSummary = {
    status: 'none' | 'school' | 'home' | 'absent';
    arrived_at: string | null;
    departed_at: string | null;
    temperature?: string | null;
    health_note?: string | null;
    absence_type?: string | null;
    absence_reason?: string | null;
    absence_note?: string | null;
    collected_by?: string | null;
    collector_override?: string | null;
    photo?: PhotoInfo | null;
    note?: string | null;
    photo_override?: boolean;
};
