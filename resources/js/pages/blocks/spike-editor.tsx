import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ComponentType } from 'react';
import type SiteEditor from '@/blocks/editor/editor';
import { parseDocument } from '@/blocks/editor/locale';
import type { SiteDocument } from '@/blocks/site-document';
import { t } from '@/i18n';

type Props = { editor: App.Http.Data.SpikeEditorData };

/**
 * Éditeur de site (essai, tâche 17). Puck est chargé À LA DEMANDE, côté navigateur seulement : ni le rendu serveur du
 * back-office ni les autres pages ne l'embarquent.
 */
export default function SpikeEditor({ editor }: Props) {
    const [Editor, setEditor] = useState<ComponentType<
        React.ComponentProps<typeof SiteEditor>
    > | null>(null);
    const [saved, setSaved] = useState(false);
    const { errors } = usePage().props;
    const document = useMemo(
        () => parseDocument(editor.documentJson),
        [editor.documentJson],
    );

    useEffect(() => {
        void import('@/blocks/editor/editor').then((module) =>
            setEditor(() => module.default),
        );
    }, []);

    const save = (next: SiteDocument) => {
        setSaved(false);
        router.post(
            editor.saveUrl,
            { document: JSON.stringify(next) },
            { preserveScroll: true, onSuccess: () => setSaved(true) },
        );
    };

    return (
        <>
            <Head title={t('blocks.editor.title')} />
            <div className="p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    {t('blocks.editor.title')}
                </h1>
                {saved ? <p role="status">{t('blocks.editor.saved')}</p> : null}
                {errors.document === undefined ? null : (
                    <p role="alert">{t('blocks.editor.invalid')}</p>
                )}
                {Editor === null ? (
                    <p>{t('blocks.editor.loading')}</p>
                ) : (
                    <Editor
                        document={document}
                        locale={editor.locale}
                        onSave={save}
                    />
                )}
            </div>
        </>
    );
}
