import { Head } from '@inertiajs/react';
import { AlertTriangle, MoreHorizontal, Plus, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { WeddingMonogram } from '@/shell/wedding-monogram';
import { useState } from 'react';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { createTranslator } from '@/i18n/translator';
import { design } from '@/i18n/fr/design';

const t = createTranslator(design);

const swatches = [
    ['bg-background border', 'design.color.background'],
    ['bg-card border', 'design.color.card'],
    ['bg-primary', 'design.color.primary'],
    ['bg-secondary', 'design.color.secondary'],
    ['bg-muted', 'design.color.muted'],
    ['bg-accent', 'design.color.accent'],
    ['bg-destructive', 'design.color.destructive'],
    ['bg-success', 'design.color.success'],
    ['bg-warning', 'design.color.warning'],
    ['bg-border', 'design.color.border'],
    ['bg-ring', 'design.color.ring'],
] as const;

const monogramSamples = [
    {
        slug: 'lea-marc',
        partnerOne: 'Léa',
        partnerTwo: 'Marc',
        date: null,
        pinRank: null,
        recentRank: null,
        venue: null,
    },
    {
        slug: 'sofia-nathan',
        partnerOne: 'Sofia',
        partnerTwo: 'Nathan',
        date: null,
        pinRank: null,
        recentRank: null,
        venue: null,
    },
    {
        slug: 'camille-jonas',
        partnerOne: 'Camille',
        partnerTwo: 'Jonas',
        date: null,
        pinRank: null,
        recentRank: null,
        venue: null,
    },
    {
        slug: 'manon-remi',
        partnerOne: 'Manon',
        partnerTwo: 'Rémi',
        date: null,
        pinRank: null,
        recentRank: null,
        venue: null,
    },
    {
        slug: 'zoe-adrien',
        partnerOne: 'Zoé',
        partnerTwo: 'Adrien',
        date: null,
        pinRank: null,
        recentRank: null,
        venue: null,
    },
    {
        slug: 'demo',
        partnerOne: null,
        partnerTwo: null,
        date: null,
        pinRank: null,
        recentRank: null,
        venue: null,
    },
] as const;

const motionTokens = [
    ['--d-fast', 'design.motion.fast'],
    ['--d-in', 'design.motion.in'],
    ['--d-slide', 'design.motion.slide'],
] as const;

function MotionDemo() {
    const [played, setPlayed] = useState(0);

    return (
        <div className="flex flex-wrap items-start gap-4">
            <Button variant="outline" onClick={() => setPlayed(played + 1)}>
                {t('design.motion.replay')}
            </Button>
            <div
                key={played}
                className="animate-in rounded-float border border-border bg-popover px-4 py-3 text-sm shadow-float duration-200 fade-in-0 slide-in-from-bottom-4"
            >
                {t('design.motion.sample')}
            </div>
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="flex flex-col gap-4">
            <h2 className="font-display text-[1.375rem]/7 font-bold tracking-[-0.015em]">
                {title}
            </h2>
            {children}
        </section>
    );
}

export default function DesignReference() {
    return (
        <>
            <Head title={t('design.title')} />
            <div className="mx-auto flex max-w-6xl flex-col gap-8 p-4 md:p-6">
                <header className="flex flex-col gap-2">
                    <h1 className="font-display text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]/[2.125rem]">
                        {t('design.title')}
                    </h1>
                    <p className="max-w-prose text-[0.9375rem]/6 text-muted-foreground">
                        {t('design.intro')}
                    </p>
                </header>

                <Section title={t('design.section.typography')}>
                    <div className="flex flex-col gap-3">
                        <p className="font-display text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]/[2.125rem]">
                            {t('design.type.h1')}
                        </p>
                        <p className="font-display text-[1.375rem]/7 font-bold tracking-[-0.015em]">
                            {t('design.type.h2')}
                        </p>
                        <p className="font-display text-lg/6 font-semibold tracking-[-0.01em]">
                            {t('design.type.h3')}
                        </p>
                        <p className="font-display text-[2rem]/9 font-bold tabular-nums">
                            {t('design.card.statValue')}
                        </p>
                        <p className="label-caps">{t('design.type.label')}</p>
                        <p className="max-w-prose text-[0.9375rem]/6">
                            {t('design.type.reading')}
                        </p>
                        <p className="text-sm">{t('design.type.ui')}</p>
                        <p className="text-[0.8125rem]/[1.125rem] text-muted-foreground">
                            {t('design.type.small')}
                        </p>
                        <p className="text-sm">
                            <a
                                href="#top"
                                className="text-primary underline decoration-1 underline-offset-4 hover:decoration-2"
                            >
                                {t('design.type.link')}
                            </a>
                        </p>
                        <p className="text-sm">{t('design.type.names')}</p>
                    </div>
                </Section>

                <Section title={t('design.section.colors')}>
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-6">
                        {swatches.map(([classes, label]) => (
                            <li key={label} className="flex flex-col gap-1.5">
                                <span
                                    className={`h-12 rounded-lg ${classes}`}
                                    aria-hidden="true"
                                />
                                <span className="text-xs font-medium">
                                    {t(label)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section title={t('design.section.buttons')}>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button>{t('design.button.default')}</Button>
                        <Button variant="outline">
                            {t('design.button.outline')}
                        </Button>
                        <Button variant="ghost">
                            {t('design.button.ghost')}
                        </Button>
                        <Button variant="link">
                            {t('design.button.link')}
                        </Button>
                        <Button variant="destructive">
                            <Trash2 aria-hidden="true" />
                            {t('design.button.destructive')}
                        </Button>
                        <Button disabled>{t('design.button.disabled')}</Button>
                        <Button disabled>
                            <Spinner />
                            {t('design.button.loading')}
                        </Button>
                        <Button size="sm">{t('design.button.small')}</Button>
                        <Button
                            size="icon"
                            variant="outline"
                            aria-label={t('design.button.icon')}
                        >
                            <Plus aria-hidden="true" />
                        </Button>
                    </div>
                </Section>

                <Section title={t('design.section.fields')}>
                    <div className="grid max-w-3xl gap-4 md:grid-cols-2">
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="ref-name">
                                {t('design.field.name')}
                            </Label>
                            <Input
                                id="ref-name"
                                placeholder={t('design.field.namePlaceholder')}
                            />
                            <p className="text-[0.8125rem]/[1.125rem] text-muted-foreground">
                                {t('design.field.help')}
                            </p>
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="ref-email">
                                {t('design.field.email')}{' '}
                                <span className="font-normal text-muted-foreground">
                                    {t('design.field.optional')}
                                </span>
                            </Label>
                            <Input
                                id="ref-email"
                                type="email"
                                aria-invalid="true"
                                aria-describedby="ref-email-error"
                                defaultValue={t('design.field.invalidValue')}
                            />
                            <p
                                id="ref-email-error"
                                className="flex items-center gap-1.5 text-[0.8125rem]/[1.125rem] text-destructive-foreground"
                            >
                                <AlertTriangle
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('design.field.error')}
                            </p>
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="ref-disabled">
                                {t('design.field.disabled')}
                            </Label>
                            <Input id="ref-disabled" disabled />
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="ref-select">
                                {t('design.field.select')}
                            </Label>
                            <Select>
                                <SelectTrigger
                                    id="ref-select"
                                    className="w-full"
                                >
                                    <SelectValue
                                        placeholder={t(
                                            'design.field.selectPlaceholder',
                                        )}
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="yes">
                                        {t('design.field.yes')}
                                    </SelectItem>
                                    <SelectItem value="no">
                                        {t('design.field.no')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex items-center gap-2">
                            <Checkbox id="ref-check" />
                            <Label htmlFor="ref-check">
                                {t('design.field.checkbox')}
                            </Label>
                        </div>
                    </div>
                </Section>

                <Section title={t('design.section.badges')}>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge>{t('design.badge.default')}</Badge>
                        <Badge variant="success">
                            {t('design.badge.success')}
                        </Badge>
                        <Badge variant="warning">
                            {t('design.badge.warning')}
                        </Badge>
                        <Badge variant="destructive">
                            {t('design.badge.destructive')}
                        </Badge>
                        <Badge variant="secondary">
                            {t('design.badge.secondary')}
                        </Badge>
                        <Badge variant="outline">
                            {t('design.badge.outline')}
                        </Badge>
                    </div>
                    <div className="grid items-start gap-3 md:grid-cols-2">
                        <Alert variant="warning">
                            <AlertTriangle aria-hidden="true" />
                            <AlertTitle>{t('design.alert.warning')}</AlertTitle>
                            <AlertDescription>
                                {t('design.alert.warningBody')}
                            </AlertDescription>
                        </Alert>
                        <Alert variant="destructive">
                            <AlertTriangle aria-hidden="true" />
                            <AlertTitle>
                                {t('design.alert.destructive')}
                            </AlertTitle>
                            <AlertDescription>
                                {t('design.alert.destructiveBody')}
                            </AlertDescription>
                        </Alert>
                    </div>
                    <div className="grid items-start gap-3 md:grid-cols-3">
                        <Alert variant="warning">
                            <AlertTriangle aria-hidden="true" />
                            <AlertTitle>
                                {t('design.alert.titleOnly')}
                            </AlertTitle>
                        </Alert>
                        <Alert>
                            <AlertTriangle aria-hidden="true" />
                            <AlertDescription>
                                {t('design.alert.descriptionOnly')}
                            </AlertDescription>
                        </Alert>
                        <Alert variant="destructive">
                            <AlertTriangle aria-hidden="true" />
                            <AlertTitle>
                                {t('design.alert.destructive')}
                            </AlertTitle>
                            <AlertDescription>
                                {t('design.alert.long')}
                            </AlertDescription>
                        </Alert>
                    </div>
                </Section>

                <Section title={t('design.section.card')}>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Card className="bg-accent">
                            <CardHeader>
                                <p className="label-caps">
                                    {t('design.card.label')}
                                </p>
                                <CardTitle>{t('design.card.title')}</CardTitle>
                                <CardDescription>
                                    {t('design.card.body')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button>{t('design.card.action')}</Button>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <p className="label-caps">
                                    {t('design.card.stat')}
                                </p>
                                <p className="font-display text-[2rem]/9 font-bold tabular-nums">
                                    {t('design.card.statValue')}
                                </p>
                            </CardHeader>
                        </Card>
                    </div>
                </Section>

                <Section title={t('design.section.table')}>
                    <Card>
                        <CardContent>
                            <Table>
                                <caption className="sr-only">
                                    {t('design.table.caption')}
                                </caption>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead>
                                            {t('design.table.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t('design.table.status')}
                                        </TableHead>
                                        <TableHead className="text-right">
                                            {t('design.table.date')}
                                        </TableHead>
                                        <TableHead className="text-right">
                                            {t('design.table.amount')}
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow>
                                        <TableCell>
                                            {t('design.table.row1Name')}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="success">
                                                {t('design.badge.success')}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {t('design.table.row1Date')}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {t('design.table.row1Amount')}
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell>
                                            {t('design.table.row2Name')}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="warning">
                                                {t('design.badge.warning')}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {t('design.table.row2Date')}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {t('design.table.row2Amount')}
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell>
                                            {t('design.table.row3Name')}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="destructive">
                                                {t('design.badge.destructive')}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {t('design.table.row3Date')}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {t('design.table.row3Amount')}
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </Section>

                <Section title={t('design.section.floating')}>
                    <div className="flex flex-wrap items-center gap-3">
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="outline">
                                    {t('design.float.dialog')}
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>
                                        {t('design.float.dialogTitle')}
                                    </DialogTitle>
                                    <DialogDescription>
                                        {t('design.float.dialogBody')}
                                    </DialogDescription>
                                </DialogHeader>
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button variant="outline" autoFocus>
                                            {t('design.float.dialogCancel')}
                                        </Button>
                                    </DialogClose>
                                    <Button variant="destructive">
                                        <Trash2 aria-hidden="true" />
                                        {t('design.float.dialogConfirm')}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                        <Popover>
                            <PopoverTrigger asChild>
                                <Button variant="outline">
                                    {t('design.float.popover')}
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent className="p-4 text-sm">
                                {t('design.float.popoverBody')}
                            </PopoverContent>
                        </Popover>
                        <Sheet>
                            <SheetTrigger asChild>
                                <Button variant="outline">
                                    {t('design.float.sheet')}
                                </Button>
                            </SheetTrigger>
                            <SheetContent>
                                <SheetHeader>
                                    <SheetTitle className="font-display">
                                        {t('design.float.sheetTitle')}
                                    </SheetTitle>
                                    <SheetDescription>
                                        {t('design.float.sheetBody')}
                                    </SheetDescription>
                                </SheetHeader>
                            </SheetContent>
                        </Sheet>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label={t('design.float.menu')}
                                >
                                    <MoreHorizontal aria-hidden="true" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent>
                                <DropdownMenuItem>
                                    {t('design.float.menuEdit')}
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem variant="destructive">
                                    <Trash2 aria-hidden="true" />
                                    {t('design.float.menuDelete')}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button
                            variant="outline"
                            onClick={() =>
                                toast(t('design.float.toastMessage'))
                            }
                        >
                            {t('design.float.toast')}
                        </Button>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button variant="ghost">
                                    {t('design.float.tooltip')}
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                {t('design.float.tooltipText')}
                            </TooltipContent>
                        </Tooltip>
                    </div>
                </Section>

                <Section title={t('design.section.weddings')}>
                    <p className="max-w-prose text-[0.9375rem]/6 text-muted-foreground">
                        {t('design.weddings.intro')}
                    </p>
                    <ul className="flex flex-wrap gap-6">
                        {monogramSamples.map((wedding) => (
                            <li
                                key={wedding.slug}
                                className="flex items-center gap-3"
                            >
                                <WeddingMonogram wedding={wedding} size="xs" />
                                <WeddingMonogram wedding={wedding} size="sm" />
                                <WeddingMonogram wedding={wedding} />
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section title={t('design.section.motion')}>
                    <p className="max-w-prose text-[0.9375rem]/6 text-muted-foreground">
                        {t('design.motion.intro')}
                    </p>
                    <ul className="flex flex-col gap-1 text-sm">
                        {motionTokens.map(([token, label]) => (
                            <li key={token} className="tabular-nums">
                                <code>{token}</code> {t(label)}
                            </li>
                        ))}
                    </ul>
                    <MotionDemo />
                </Section>

                <Section title={t('design.section.loading')}>
                    <div className="flex flex-wrap items-center gap-4">
                        <Skeleton
                            className="h-6 w-40"
                            aria-label={t('design.loading.skeleton')}
                        />
                        <Spinner aria-label={t('design.loading.spinner')} />
                        <Avatar>
                            <AvatarFallback>
                                {t('design.loading.initials')}
                            </AvatarFallback>
                        </Avatar>
                    </div>
                </Section>
            </div>
        </>
    );
}
