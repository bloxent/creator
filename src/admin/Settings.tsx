import { http, NumberInput, Switch, TextArea, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, get, why, type Mode } from '../api';
import { Choices, Field, Pending, Quiet, Save } from '../parts';
import { useWords } from '../words';

interface Options {
    open: boolean;
    mode: Mode;
    count_all: boolean;
    approve: boolean;
    promise: number;
    resize: boolean;
    delete: boolean;
    install: number;
    text: string;
    zrzur: boolean;
    mail: boolean;
}

export default function Settings({ dirty, onDirty }: { dirty: boolean; onDirty: (yes: boolean) => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const { data, error, refetch } = useQuery({ queryKey: ['creat-admin', 'options'], queryFn: () => get<Options>(`${ADMIN}/options`), refetchOnWindowFocus: false });
    const [own, setOwn] = useState<Partial<Options>>({});
    const [busy, setBusy] = useState(false);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    const now = { ...data, ...own };
    const set = (some: Partial<Options>) => {
        const next = { ...own, ...some };
        setOwn(next);
        onDirty((Object.keys(next) as (keyof Options)[]).some((key) => next[key] !== data[key]));
    };
    const undo = () => {
        setOwn({});
        onDirty(false);
    };
    const save = async () => {
        setBusy(true);
        try {
            client.setQueryData(['creat-admin', 'options'], (await http.put<Options>(`${ADMIN}/options`, own)).data);
            undo();
            void client.invalidateQueries({ queryKey: ['creat-admin'] });
            void client.invalidateQueries({ queryKey: ['creat'] });
            toast.success(t('saved'));
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(false);
    };
    return (
        <>
            <section className='creat-box'>
                <h2>{t('set.count')}</h2>
                <Choices
                    label={t('set.mode')}
                    now={now.mode}
                    onChange={(mode) => set({ mode })}
                    columns
                    all={[
                        { id: 'strict' as const, name: t('set.strict'), text: t('set.strict_text') },
                        { id: 'running' as const, name: t('set.running'), text: t('set.running_text') },
                    ]}
                />
                {now.mode === 'running' && (
                    <>
                        <Field label={t('set.promise')} help={t('set.promise_help')}>
                            {(id) => <NumberInput id={id} min={100} max={1000} value={now.promise} onValueChange={(value) => set({ promise: value ?? 100 })} />}
                        </Field>
                        <Quiet>{t('door.noticed')}</Quiet>
                    </>
                )}
                <Switch checked={now.count_all} onChange={(count_all) => set({ count_all })} label={t('set.count_all')} description={t('set.count_all_help')} controlPosition='end' />
            </section>
            <section className='creat-box'>
                <h2>{t('set.people')}</h2>
                <Switch checked={now.open} onChange={(open) => set({ open })} label={t('set.open')} description={t('set.open_help')} controlPosition='end' />
                <Switch checked={now.approve} onChange={(approve) => set({ approve })} label={t('set.approve')} description={t('set.approve_help')} controlPosition='end' />
                <Switch checked={now.resize} onChange={(resize) => set({ resize })} label={t('set.resize')} description={t('set.resize_help')} controlPosition='end' />
                <Switch checked={now.delete} onChange={(yes) => set({ delete: yes })} label={t('set.delete')} description={t('set.delete_help')} controlPosition='end' />
                <Field label={t('set.text')} help={t('set.text_help')}>
                    {(id) => <TextArea id={id} rows={3} maxLength={500} value={now.text} onChange={(event) => set({ text: event.target.value })} />}
                </Field>
                <Field label={t('set.install')} help={t('set.install_help')}>
                    {(id) => <NumberInput id={id} min={5} max={1440} value={now.install} onValueChange={(value) => set({ install: value ?? 120 })} />}
                </Field>
            </section>
            <section className='creat-box'>
                <h2>{t('set.tell')}</h2>
                <Quiet>{t(data.zrzur ? 'set.tell_zrzur' : data.mail ? 'set.tell_mail' : 'set.tell_none')}</Quiet>
            </section>
            {dirty && <Save busy={busy} onSave={() => void save()} onUndo={undo} />}
        </>
    );
}
