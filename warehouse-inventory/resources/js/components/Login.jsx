import React, { useState } from 'react';
import { useNavigate, Link } from 'react-router-dom';
import axios from 'axios';

const Login = ({ setAuth }) => {
    const [email, setEmail] = useState('test@example.com'); // pre-filled for convenience
    const [password, setPassword] = useState('password');
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const navigate = useNavigate();

    const handleLogin = async (e) => {
        e.preventDefault();
        setError('');
        setLoading(true);

        try {
            // First, get the CSRF cookie for Sanctum SPA auth
            await axios.get('/sanctum/csrf-cookie');
            
            // Then, post login credentials
            await axios.post('/api/login', { email, password });
            
            setAuth(true);
            navigate('/');
        } catch (err) {
            setError(err.response?.data?.message || 'Login failed. Please check your credentials.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="d-flex align-items-center justify-content-center" style={{ minHeight: '100vh', background: 'linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%)' }}>
            <div className="card shadow-lg border-0 rounded-4" style={{ width: '100%', maxWidth: '400px' }}>
                <div className="card-body p-5">
                    <div className="text-center mb-4">
                        <h2 className="fw-bold text-dark mb-1">Welcome Back</h2>
                        <p className="text-muted">Sign in to Inventory Intelligence</p>
                    </div>

                    {error && <div className="alert alert-danger rounded-3 p-2 text-center" style={{ fontSize: '0.9rem' }}>{error}</div>}

                    <form onSubmit={handleLogin}>
                        <div className="mb-3">
                            <label className="form-label text-muted fw-semibold small">Email Address</label>
                            <input 
                                type="email" 
                                className="form-control form-control-lg bg-light border-0" 
                                placeholder="name@example.com"
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                required 
                            />
                        </div>
                        <div className="mb-4">
                            <label className="form-label text-muted fw-semibold small">Password</label>
                            <input 
                                type="password" 
                                className="form-control form-control-lg bg-light border-0" 
                                placeholder="••••••••"
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                required 
                            />
                        </div>
                        <button type="submit" className="btn btn-primary btn-lg w-100 rounded-pill shadow-sm mb-3" disabled={loading}>
                            {loading ? <span className="spinner-border spinner-border-sm me-2"></span> : null}
                            Sign In
                        </button>
                    </form>

                    <div className="text-center mt-3">
                        <p className="text-muted small">
                            Don't have an account? <Link to="/signup" className="text-decoration-none fw-semibold">Sign Up</Link>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default Login;
