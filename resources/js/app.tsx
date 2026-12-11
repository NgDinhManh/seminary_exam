import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import NotificationCenter from './NotificationCenter';

void createInertiaApp({
    title: (title) => title ? title + ' · Ôn thi CV' : 'Ôn thi CV',
    resolve: (name) => resolvePageComponent('./Pages/' + name + '.tsx', import.meta.glob('./Pages/*.tsx')),
    setup({ el, App, props }) {
        createRoot(el).render(<>
            <App {...props} />
            <NotificationCenter initialProps={props.initialPage.props} />
        </>);
    },
});
