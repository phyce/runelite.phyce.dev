import { card as ogRewindCard, year as ogRewindYear } from '@/actions/App/Http/Controllers/RewindImageController';
import { month as rewindMonth, year as rewindYear } from '@/routes/rewind';

export const notPages = [ogRewindYear, ogRewindCard];

export const pages = [rewindYear, rewindMonth];
