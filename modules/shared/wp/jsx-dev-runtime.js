// Development builds compile JSX to jsxDEV: map it to the production runtime (see ./jsx-runtime.js)
import { Fragment, jsx } from './jsx-runtime.js';

export { Fragment };
export const jsxDEV = (type, props, key) => jsx(type, props, key);
