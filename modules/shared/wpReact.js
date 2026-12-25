import { fileURLToPath } from 'node:url'

const shim = (name) => fileURLToPath(new URL(`./wp/${name}`, import.meta.url))

/**
 * Vite plugin for the free plugin's apps: "react", "react-dom" and the JSX runtime resolve to
 * the React that WordPress ships (script handles react, react-dom and react-jsx-runtime, so
 * window.React, window.ReactDOM and window.ReactJSXRuntime). The apps ship no React of their own
 * (WordPress.org does not allow copies of libraries that are in core). PHP enqueues the bundles
 * with ModuleManager::REACT_DEPS as dependencies.
 */
export function wpReact() {
    return {
        name: 'wisecampaign-wp-react',
        config: () => ({
            resolve: {
                alias: [
                    { find: /^react\/jsx-runtime$/, replacement: shim('jsx-runtime.js') },
                    { find: /^react\/jsx-dev-runtime$/, replacement: shim('jsx-dev-runtime.js') },
                    { find: /^react-dom\/client$/, replacement: shim('react-dom-client.js') },
                    { find: /^react-dom$/, replacement: shim('react-dom.js') },
                    { find: /^react$/, replacement: shim('react.js') },
                ],
            },
        }),
    }
}
