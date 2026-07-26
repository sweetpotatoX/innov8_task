import './bootstrap'; // Laravel's default axios bootstrap
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap';
import $ from 'jquery';
window.$ = window.jQuery = $;

import React, { useState, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter as Router, Routes, Route, Navigate } from 'react-router-dom';
import axios from 'axios';

import Dashboard from './components/Dashboard';
import Login from './components/Login';
import Signup from './components/Signup';

// Configure Axios for Laravel Sanctum SPA
axios.defaults.withCredentials = true;
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const App = () => {
    const [auth, setAuth] = useState(false);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        // Check if user is authenticated on initial load
        axios.get('/api/user')
            .then(() => setAuth(true))
            .catch(() => setAuth(false))
            .finally(() => setLoading(false));
    }, []);

    if (loading) {
        return <div className="d-flex justify-content-center align-items-center vh-100">
            <div className="spinner-border text-primary" role="status"></div>
        </div>;
    }

    return (
        <Router>
            <Routes>
                <Route path="/login" element={auth ? <Navigate to="/" /> : <Login setAuth={setAuth} />} />
                <Route path="/signup" element={auth ? <Navigate to="/" /> : <Signup setAuth={setAuth} />} />
                <Route path="/" element={auth ? <Dashboard setAuth={setAuth} /> : <Navigate to="/login" />} />
            </Routes>
        </Router>
    );
};

class ErrorBoundary extends React.Component {
    constructor(props) {
        super(props);
        this.state = { hasError: false, error: null };
    }

    static getDerivedStateFromError(error) {
        return { hasError: true, error };
    }

    componentDidCatch(error, errorInfo) {
        console.error("React ErrorBoundary caught an error:", error, errorInfo);
    }

    render() {
        if (this.state.hasError) {
            return (
                <div className="container py-5 text-center">
                    <div className="alert alert-danger shadow-sm rounded-4 p-5">
                        <i className="bi bi-exclamation-triangle-fill display-1 text-danger mb-3 d-block"></i>
                        <h3 className="fw-bold">Something went wrong</h3>
                        <p className="text-body-secondary mb-4">{this.state.error?.toString()}</p>
                        <button className="btn btn-primary rounded-pill px-4" onClick={() => window.location.reload()}>
                            Reload Page
                        </button>
                    </div>
                </div>
            );
        }
        return this.props.children;
    }
}

const rootElement = document.getElementById('root');
if (rootElement) {
    const root = createRoot(rootElement);
    root.render(
        <ErrorBoundary>
            <App />
        </ErrorBoundary>
    );
}
