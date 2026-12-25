// Add-on plugins (wiseCampaign Pro) add their own options to a module's admin app through this
// registry. ModuleManager::register_extension() loads an add-on's script right after the app's
// script; the add-on calls window.wiseCampaignExtensions.register(moduleId, parts) and the app
// re-renders. An add-on is built against the React the app exposes here, so both share one React.
import React, { useEffect, useState } from 'react';
import * as jsxRuntime from 'react/jsx-runtime';

const EVENT = 'wisecampaign:extensions';

const registry = (window.wiseCampaignExtensions = window.wiseCampaignExtensions || {});
registry.hosts = registry.hosts || {};
registry.modules = registry.modules || {};
if (!registry.register) {
    registry.register = (moduleId, parts) => {
        registry.modules[moduleId] = { ...(registry.modules[moduleId] || {}), ...parts };
        window.dispatchEvent(new CustomEvent(EVENT, { detail: moduleId }));
    };
}

/**
 * Shares this app's React with the add-ons for moduleId. Call it before the app renders.
 */
export function exposeHost(moduleId) {
    registry.hosts[moduleId] = { React, jsxRuntime };
}

/**
 * The parts add-ons registered for moduleId ({} when none). Re-renders when one registers.
 */
export function useExtension(moduleId) {
    const [, setVersion] = useState(0);
    useEffect(() => {
        const onRegister = (e) => {
            if (e.detail === moduleId) setVersion((v) => v + 1);
        };
        window.addEventListener(EVENT, onRegister);
        return () => window.removeEventListener(EVENT, onRegister);
    }, [moduleId]);
    return registry.modules[moduleId] || {};
}
