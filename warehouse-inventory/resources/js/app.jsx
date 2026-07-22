import './bootstrap'; // Laravel's default axios bootstrap
import 'bootstrap/dist/css/bootstrap.min.css'; // Bootstrap CSS
import 'bootstrap'; // Bootstrap JS (requires jQuery and Popper.js historically, but Bootstrap 5 doesn't strictly need jQuery. Still good to import)

import $ from 'jquery';
window.$ = window.jQuery = $; // Make jQuery globally available just in case

import React from 'react';
import { createRoot } from 'react-dom/client';
import Dashboard from './components/Dashboard';

const rootElement = document.getElementById('root');
if (rootElement) {
    const root = createRoot(rootElement);
    root.render(
        <React.StrictMode>
            <Dashboard />
        </React.StrictMode>
    );
}
