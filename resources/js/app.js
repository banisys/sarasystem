import { createApp, h } from 'vue';
import { createInertiaApp, usePage } from '@inertiajs/vue3';
import { route as ziggyRoute } from 'ziggy-js';

const appName = import.meta.env.VITE_APP_NAME || 'madreseyeto';

const appPages = import.meta.glob('./Pages/**/*.vue');
const modulePages = import.meta.glob('../../Modules/*/resources/js/Pages/**/*.vue');

function route(name, params, absolute, config = typeof Ziggy !== 'undefined' ? Ziggy : globalThis.Ziggy) {
    const branch = usePage().props?.tenant?.current?.slug;
    const branchRoute = `panel-branch.${name}`;

    if (branch && name && config?.routes[branchRoute]) {
        return ziggyRoute(branchRoute, params, absolute, {
            ...config,
            defaults: { ...config.defaults, panelBranch: branch },
        });
    }

    return ziggyRoute(name, params, absolute, config);
}

// Script code calls the global `route` (from @routes), not the template's; both
// must add the current branch, or actions on /profile/{branch}/… pages go to the
// branchless URL and use the session's branch instead (ADR 0093).
globalThis.route = route;

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    // "Welcome" is resources/js/Pages/Welcome.vue; "Exam::Attempts/Show" is a module page,
    // Modules/Exam/resources/js/Pages/Attempts/Show.vue (docs/decisions/0005-modules.md).
    resolve: (name) => {
        const [module, page] = name.includes('::') ? name.split('::') : [null, name];
        const path = module ? `../../Modules/${module}/resources/js/Pages/${page}.vue` : `./Pages/${page}.vue`;
        const loader = (module ? modulePages : appPages)[path];

        if (!loader) {
            throw new Error(`Inertia page [${name}] not found at ${path}.`);
        }

        return loader();
    },
    setup({ el, App, props, plugin }) {
        createApp({
            render: () => h(App, props),
        })
            .use(plugin)
            .use({
                install(app) {
                    app.config.globalProperties.route = route;
                    app.provide('route', route);
                },
            })
            .mount(el);
    },
    progress: {
        color: '#7c3aed',
    },
});
