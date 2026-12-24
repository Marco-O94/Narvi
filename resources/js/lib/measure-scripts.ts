import type { MeasurementScript } from '@/lib/measure';

/** The scripts that the active modules publish, by path. None is downloaded before it is called. */
export const scripts = import.meta.glob<{ default: MeasurementScript }>(
    '../measurement/*/*.ts',
);
