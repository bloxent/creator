import './styles.css';
import { definePterodactylExtension, useCurrentUser } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ADMIN, get } from './api';
import { Here, Near, Settings } from './Near';
import { named } from './named';

/** How many wishes wait for an answer. */
function useWaiting() {
    const user = useCurrentUser();
    const { data } = useQuery({ queryKey: ['creat-admin', 'count'], enabled: !!user?.rootAdmin, queryFn: () => get<{ waiting: number }>(`${ADMIN}/count`), refetchInterval: 60_000 });
    return data?.waiting || undefined;
}

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('people', named(() => import('./People')));
        screens.register('admin', named(() => import('./Admin')), { badge: useWaiting });
        slots.register('dashboard.before', Near);
        slots.register('server.console.before', Here);
        slots.register('server.settings.after', Settings);
    },
});
