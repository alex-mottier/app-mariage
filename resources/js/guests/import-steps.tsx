import { Link, router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    columnLabel,
    dataRowCount,
    failureText,
    FIELDS,
    fromSelectValue,
    isMappingComplete,
    mappingPayload,
    megabytes,
    NONE,
    problemText,
    toSelectValue,
    type ColumnMapping,
} from '@/guests/import-form';
import { t } from '@/guests/import-t';
import { guests as guestsRoute } from '@/routes/wedding';
import { discard, stage, start } from '@/routes/wedding/guests/import';

type ImportPage = App.Domains.Guests.Public.Data.GuestImportPageData;
type Import = App.Domains.Guests.Public.Data.GuestImportData;

/** Intervalle entre deux relectures de l'état pendant que le job travaille. */
const POLL_MS = 1500;

/** Étape 1 : envoyer un fichier ou coller des lignes. Rien n'est ajouté avant la vérification des colonnes. */
export function UploadStep({ page, slug }: { page: ImportPage; slug: string }) {
    const [file, setFile] = useState<File | null>(null);
    const [text, setText] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);

    const send = (body: Record<string, File | string>) =>
        router.post(stage(slug).url, body, {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
            onError: (received) => setErrors(received),
            onSuccess: () => setErrors({}),
        });

    const submitFile = (event: FormEvent) => {
        event.preventDefault();

        if (file !== null) {
            send({ file });
        }
    };

    const submitText = (event: FormEvent) => {
        event.preventDefault();

        if (text.trim() !== '') {
            send({ text });
        }
    };

    return (
        <div className="space-y-6" aria-busy={sending}>
            <p className="max-w-prose text-sm text-muted-foreground">
                {t('guests.import.intro')}
            </p>
            <p className="text-sm text-muted-foreground">
                {t('guests.import.limits', {
                    rows: page.maxRows,
                    size: megabytes(page.maxBytes),
                    slots: page.remainingSlots,
                })}
            </p>
            <div className="grid gap-6 md:grid-cols-[1fr_auto_1fr] md:items-start">
                <form
                    onSubmit={submitFile}
                    className="space-y-3 rounded-lg border p-4"
                    data-test="import-file"
                >
                    <h2 className="text-sm font-semibold">
                        {t('guests.import.file.legend')}
                    </h2>
                    <div className="space-y-1.5">
                        <Label htmlFor="import-file">
                            {t('guests.import.file.label')}
                        </Label>
                        <Input
                            id="import-file"
                            type="file"
                            accept=".csv,.xlsx,.txt,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            aria-invalid={errors.file !== undefined}
                            aria-describedby="import-file-error"
                            onChange={(event) =>
                                setFile(event.target.files?.[0] ?? null)
                            }
                        />
                        <InputError
                            message={errors.file}
                            id="import-file-error"
                            role="alert"
                        />
                    </div>
                    <Button type="submit" disabled={file === null || sending}>
                        {sending && <Spinner />}
                        {t('guests.import.file.send')}
                    </Button>
                </form>
                <p
                    className="self-center text-center text-sm text-muted-foreground"
                    aria-hidden="true"
                >
                    {t('guests.import.or')}
                </p>
                <form
                    onSubmit={submitText}
                    className="space-y-3 rounded-lg border p-4"
                    data-test="import-paste"
                >
                    <h2 className="text-sm font-semibold">
                        {t('guests.import.paste.legend')}
                    </h2>
                    <div className="space-y-1.5">
                        <Label htmlFor="import-text">
                            {t('guests.import.paste.label')}
                        </Label>
                        <textarea
                            id="import-text"
                            value={text}
                            rows={6}
                            spellCheck={false}
                            autoComplete="off"
                            aria-invalid={errors.text !== undefined}
                            aria-describedby="import-text-hint import-text-error"
                            onChange={(event) => setText(event.target.value)}
                            className="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 font-mono text-base transition-colors duration-[120ms] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/25 aria-invalid:border-destructive md:text-sm"
                        />
                        <p
                            id="import-text-hint"
                            className="text-xs text-muted-foreground"
                        >
                            {t('guests.import.paste.hint')}
                        </p>
                        <InputError
                            message={errors.text}
                            id="import-text-error"
                            role="alert"
                        />
                    </div>
                    <Button
                        type="submit"
                        disabled={text.trim() === '' || sending}
                    >
                        {sending && <Spinner />}
                        {t('guests.import.paste.send')}
                    </Button>
                </form>
            </div>
        </div>
    );
}

/** Étape 2 : correspondance des colonnes (pré-remplie), aperçu des 5 premières lignes, lancement. */
export function MappingStep({
    current,
    slug,
}: {
    current: Import;
    slug: string;
}) {
    const [mapping, setMapping] = useState<ColumnMapping>(current.mapping);
    const [hasHeader, setHasHeader] = useState(current.hasHeader);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const rows = dataRowCount(current.rowCount, hasHeader);
    const complete = isMappingComplete(mapping);
    // Sans ligne de titres, la première ligne est une donnée : elle entre dans l'aperçu, qui reste de la même taille.
    const previewRows = hasHeader
        ? current.preview
        : [current.headers, ...current.preview].slice(
              0,
              Math.max(current.preview.length, 1),
          );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!complete) {
            return;
        }

        router.post(
            start({ wedding: slug, import: current.id }).url,
            { has_header: hasHeader, mapping: mappingPayload(mapping) },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (received) => setErrors(received),
            },
        );
    };

    const cancel = () =>
        router.delete(discard({ wedding: slug, import: current.id }).url);

    return (
        <form onSubmit={submit} className="space-y-6" aria-busy={processing}>
            <div className="space-y-1">
                <h2 className="text-lg font-semibold">
                    {t('guests.import.map.title')}
                </h2>
                <p className="max-w-prose text-sm text-muted-foreground">
                    {t('guests.import.map.text')}
                </p>
            </div>
            <div className="flex items-center gap-2">
                <Checkbox
                    id="import-header"
                    checked={hasHeader}
                    onCheckedChange={(checked) =>
                        setHasHeader(checked === true)
                    }
                />
                <Label htmlFor="import-header">
                    {t('guests.import.map.header')}
                </Label>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {FIELDS.map((field) => (
                    <div key={field.key} className="space-y-1.5">
                        <Label htmlFor={`map-${field.key}`}>
                            {t(field.label)}
                        </Label>
                        <Select
                            value={toSelectValue(mapping[field.key])}
                            onValueChange={(value) =>
                                setMapping((current) => ({
                                    ...current,
                                    [field.key]: fromSelectValue(value),
                                }))
                            }
                        >
                            <SelectTrigger
                                id={`map-${field.key}`}
                                className="w-full"
                                aria-required={field.required}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {(!field.required ||
                                    mapping[field.key] === null) && (
                                    <SelectItem value={NONE}>
                                        {t('guests.import.map.none')}
                                    </SelectItem>
                                )}
                                {current.headers.map((header, index) => (
                                    <SelectItem
                                        key={index}
                                        value={String(index)}
                                    >
                                        {columnLabel(
                                            index,
                                            hasHeader ? header : undefined,
                                        )}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {field.key === 'household' && (
                            <p className="text-xs text-muted-foreground">
                                {t('guests.import.map.householdHint')}
                            </p>
                        )}
                        {field.key === 'kind' && (
                            <p className="text-xs text-muted-foreground">
                                {t('guests.import.kind.hint')}
                            </p>
                        )}
                    </div>
                ))}
            </div>
            <InputError message={errors.mapping} role="alert" />
            <section
                aria-labelledby="import-preview-title"
                className="space-y-2"
            >
                <h3 id="import-preview-title" className="text-sm font-semibold">
                    {t('guests.import.preview.title', {
                        count: previewRows.length,
                    })}
                </h3>
                {previewRows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('guests.import.preview.empty')}
                    </p>
                ) : (
                    <div className="rounded-lg border">
                        <Table>
                            <caption className="sr-only">
                                {t('guests.import.preview.caption')}
                            </caption>
                            <TableHeader>
                                <TableRow>
                                    {current.headers.map((header, index) => (
                                        <TableHead key={index} scope="col">
                                            {columnLabel(
                                                index,
                                                hasHeader ? header : undefined,
                                            )}
                                        </TableHead>
                                    ))}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {previewRows.map((row, at) => (
                                    <TableRow key={at}>
                                        {current.headers.map((_, index) => (
                                            <TableCell key={index}>
                                                {row[index] ?? ''}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </section>
            <div className="flex flex-wrap gap-3">
                <Button
                    type="submit"
                    disabled={!complete || rows === 0 || processing}
                >
                    {processing && <Spinner />}
                    {rows === 1
                        ? t('guests.import.startOne')
                        : t('guests.import.start', { count: rows })}
                </Button>
                <Button type="button" variant="outline" onClick={cancel}>
                    {t('guests.import.cancel')}
                </Button>
            </div>
        </form>
    );
}

/** Étape 3 : le job travaille. La page relit l'état jusqu'à la fin (aucune donnée de personne dans la relecture). */
export function ProgressStep() {
    useEffect(() => {
        const timer = window.setInterval(
            () => router.reload({ only: ['importPage'] }),
            POLL_MS,
        );

        return () => window.clearInterval(timer);
    }, []);

    return (
        <section
            className="flex items-start gap-3 rounded-lg border p-6"
            role="status"
            aria-live="polite"
        >
            <Spinner className="mt-1" />
            <div>
                <h2 className="text-lg font-semibold">
                    {t('guests.import.running.title')}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    {t('guests.import.running.text')}
                </p>
            </div>
        </section>
    );
}

/** Étape 4 : résultat (invités ajoutés, lignes écartées avec leur raison) ou échec (rien n'a été ajouté). */
export function ResultStep({
    current,
    slug,
}: {
    current: Import;
    slug: string;
}) {
    const failed = current.status === 'failed';
    const people =
        current.peopleCreated === 0
            ? t('guests.import.done.nobody')
            : current.peopleCreated === 1
              ? t('guests.import.done.onePerson')
              : t('guests.import.done.people', {
                    count: current.peopleCreated,
                });

    return (
        <div className="space-y-6">
            <section
                className="rounded-lg border p-6"
                role="status"
                aria-live="polite"
            >
                <h2 className="text-lg font-semibold">
                    {failed
                        ? t('guests.import.failed.title')
                        : t('guests.import.done.title')}
                </h2>
                <p className="mt-2 text-sm text-muted-foreground">
                    {failed
                        ? failureText(current.failureReason)
                        : t('guests.import.done.summary', {
                              people,
                              households: householdsText(
                                  current.householdsCreated,
                              ),
                          })}
                </p>
                {!failed && current.rowsSkipped > 0 && (
                    <p className="mt-1 text-sm">
                        {current.rowsSkipped === 1
                            ? t('guests.import.done.skippedOne')
                            : t('guests.import.done.skipped', {
                                  count: current.rowsSkipped,
                              })}
                    </p>
                )}
            </section>
            {current.problems.length > 0 && (
                <section
                    aria-labelledby="import-problems-title"
                    className="space-y-2"
                >
                    <h3
                        id="import-problems-title"
                        className="text-sm font-semibold"
                    >
                        {t('guests.import.problems.title')}
                    </h3>
                    <div className="rounded-lg border">
                        <Table>
                            <caption className="sr-only">
                                {t('guests.import.problems.caption')}
                            </caption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">
                                        {t('guests.import.problems.row')}
                                    </TableHead>
                                    <TableHead scope="col">
                                        {t('guests.import.problems.reason')}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {current.problems.map((problem) => (
                                    <TableRow key={problem.row}>
                                        <TableCell>{problem.row}</TableCell>
                                        <TableCell>
                                            {problemText(problem.reason)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                    {current.rowsSkipped > current.problems.length && (
                        <p className="text-xs text-muted-foreground">
                            {t('guests.import.problems.more')}
                        </p>
                    )}
                </section>
            )}
            <div className="flex flex-wrap gap-3">
                <Link href={guestsRoute(slug).url} className={buttonVariants()}>
                    {t('guests.import.done.list')}
                </Link>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        router.delete(
                            discard({ wedding: slug, import: current.id }).url,
                        )
                    }
                >
                    {t('guests.import.done.again')}
                </Button>
            </div>
        </div>
    );
}

const householdsText = (count: number): string =>
    count === 0
        ? t('guests.import.done.noHousehold')
        : count === 1
          ? t('guests.import.done.oneHousehold')
          : t('guests.import.done.households', { count });
