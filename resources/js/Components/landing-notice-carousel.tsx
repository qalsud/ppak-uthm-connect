import { ArrowRight, ChevronLeft, ChevronRight, Megaphone } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Button } from '@/Components/ui/button';
import { formatDate } from '@/lib/date';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type LandingNoticePhoto = {
    id: number;
    url: string;
    thumb: string;
};

export type LandingNotice = {
    id: number;
    title: string;
    excerpt: string;
    description: string;
    date: string | null;
    pinned: boolean;
    photos: LandingNoticePhoto[];
};

/**
 * Horizontal public notice carousel.
 *
 * Advances every `interval` ms unless the visitor is hovering/focusing the
 * carousel or prefers reduced motion. Manual controls are always available.
 */
export default function LandingNoticeCarousel({
    notices,
    interval = 8000,
    onOpen,
}: {
    notices: LandingNotice[];
    interval?: number;
    onOpen: (notice: LandingNotice) => void;
}) {
    const { t } = useI18n();
    const [index, setIndex] = useState(0);
    const [paused, setPaused] = useState(false);
    const [reduceMotion, setReduceMotion] = useState(false);

    useEffect(() => {
        const media = window.matchMedia('(prefers-reduced-motion: reduce)');
        const update = () => setReduceMotion(media.matches);

        update();
        media.addEventListener('change', update);

        return () => media.removeEventListener('change', update);
    }, []);

    useEffect(() => {
        if (index >= notices.length) {
            setIndex(0);
        }
    }, [index, notices.length]);

    useEffect(() => {
        if (notices.length < 2 || paused || reduceMotion) {
            return;
        }

        const id = window.setInterval(() => {
            setIndex((current) => (current + 1) % notices.length);
        }, Math.max(3000, interval));

        return () => window.clearInterval(id);
    }, [index, interval, notices.length, paused, reduceMotion]);

    if (notices.length === 0) {
        return null;
    }

    const goTo = (next: number) => {
        setIndex((next + notices.length) % notices.length);
    };

    return (
        <div
            role="region"
            aria-roledescription="carousel"
            aria-label={t('landing.news_title')}
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocusCapture={() => setPaused(true)}
            onBlurCapture={() => setPaused(false)}
        >
            <div className="overflow-hidden rounded-3xl border border-brand-navy/15 bg-white shadow-sm">
                <div
                    className="flex transition-transform duration-700 ease-out motion-reduce:transition-none"
                    style={{ transform: `translateX(-${index * 100}%)` }}
                    aria-live="off"
                >
                    {notices.map((notice, i) => {
                        const cover = notice.photos[0] ?? null;

                        return (
                            <article
                                key={notice.id}
                                role="group"
                                aria-roledescription="slide"
                                aria-label={`${i + 1} / ${notices.length}`}
                                aria-hidden={i !== index}
                                className="w-full shrink-0"
                            >
                                <div className="grid md:grid-cols-2">
                                    <div className="relative aspect-[16/10] overflow-hidden bg-brand-navy md:aspect-auto md:min-h-[340px]">
                                        <div
                                            aria-hidden="true"
                                            className="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-brand-navy via-brand-navy-soft to-brand-blue"
                                        >
                                            <div className="text-center text-white/80">
                                                <Megaphone className="mx-auto size-10" />
                                                <p className="mt-3 text-[10px] font-semibold uppercase tracking-[0.25em]">
                                                    PPAK UTHM
                                                </p>
                                            </div>
                                        </div>

                                        {cover && (
                                            <img
                                                src={cover.url}
                                                alt={notice.title}
                                                draggable={false}
                                                loading={i === 0 ? 'eager' : 'lazy'}
                                                className="absolute inset-0 size-full object-cover"
                                            />
                                        )}
                                        <div className="absolute inset-0 bg-gradient-to-t from-black/25 via-transparent to-transparent" />
                                    </div>

                                    <div className="flex flex-col justify-center p-5 sm:p-7 md:p-8">
                                        <div className="flex flex-wrap items-center gap-2 text-[11px] font-medium text-muted-foreground">
                                            {notice.pinned && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-accent px-2.5 py-0.5 text-accent-foreground">
                                                    {t('landing.news_pinned')}
                                                </span>
                                            )}
                                            <span>{formatDate(notice.date)}</span>
                                        </div>

                                        <h3 className="mt-3 line-clamp-3 text-lg font-semibold leading-snug text-foreground sm:text-xl">
                                            {notice.title}
                                        </h3>
                                        <p className="mt-2 line-clamp-4 text-sm leading-relaxed text-muted-foreground">
                                            {notice.excerpt}
                                        </p>

                                        <button
                                            type="button"
                                            onClick={() => onOpen(notice)}
                                            tabIndex={i === index ? 0 : -1}
                                            className="mt-5 inline-flex w-fit items-center gap-1.5 text-sm font-semibold text-primary"
                                        >
                                            {t('landing.news_read_more')}
                                            <ArrowRight className="size-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </article>
                        );
                    })}
                </div>
            </div>

            {notices.length > 1 && (
                <div className="mt-3 flex items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-0.5">
                        {notices.map((notice, i) => (
                            <button
                                key={notice.id}
                                type="button"
                                onClick={() => goTo(i)}
                                aria-label={`${t('landing.news_title')} ${i + 1}`}
                                aria-current={i === index ? 'true' : undefined}
                                className="flex h-7 min-w-7 items-center justify-center rounded-full px-1"
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'h-1.5 rounded-full transition-all',
                                        i === index ? 'w-6 bg-brand-navy' : 'w-1.5 bg-brand-navy/25',
                                    )}
                                />
                            </button>
                        ))}
                    </div>

                    <div className="flex shrink-0 items-center gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-8 rounded-full"
                            onClick={() => goTo(index - 1)}
                            aria-label={t('landing.news_previous')}
                        >
                            <ChevronLeft className="size-4" aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-8 rounded-full"
                            onClick={() => goTo(index + 1)}
                            aria-label={t('landing.news_next')}
                        >
                            <ChevronRight className="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}
