// JSX compiles to these: WordPress's JSX runtime (script handle "react-jsx-runtime", WordPress 6.6+),
// see ../wpReact.js. Without it, the same calls go through React.createElement.
const React = window.React;
const runtime = window.ReactJSXRuntime || {
    Fragment: React.Fragment,
    jsx: (type, props, key) => React.createElement(type, key === undefined ? props : { ...props, key }),
};

export const Fragment = runtime.Fragment;
export const jsx = runtime.jsx;
export const jsxs = runtime.jsxs || runtime.jsx;
