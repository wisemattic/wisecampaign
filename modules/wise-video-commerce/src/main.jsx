import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App.jsx'
import './index.css'
import { exposeHost } from '../../shared/extensions.js'

// wiseCampaign Pro's reels options render inside this app, with this app's React
exposeHost('wise-video-commerce')

const rootElement = document.getElementById('wise-video-commerce-app')
if (rootElement) {
    ReactDOM.createRoot(rootElement).render(
        <React.StrictMode>
            <App />
        </React.StrictMode>,
    )
}
