import { Head } from '@inertiajs/react';
import { BlocksRenderer } from '@/blocks/views';
import type { GuestBlock } from '@/blocks/views/types';
import { t } from '@/guest/i18n';

type Props = { blocks: GuestBlock[] };

export default function Site({ blocks }: Props) {
    return (
        <>
            <Head title={t('guest.site.title')} />
            <BlocksRenderer blocks={blocks} />
        </>
    );
}
