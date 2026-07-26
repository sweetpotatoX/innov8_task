import React, { useState } from 'react';
import { useNavigate, Link } from 'react-router-dom';
import axios from 'axios';

const Signup = ({ setAuth }) => {
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const navigate = useNavigate();

    const handleSignup = async (e) => {
        e.preventDefault();
        setError('');
        setLoading(true);

        try {
            await axios.get('/sanctum/csrf-cookie');
            
            await axios.post('/api/register', { 
                name, 
                email, 
                password,
                password_confirmation: passwordConfirmation
            });
            
            setAuth(true);
            navigate('/');
        } catch (err) {
            setError(err.response?.data?.message || 'Registration failed. Please try again.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="d-flex align-items-center justify-content-center" style={{ minHeight: '100vh', background: 'linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%)' }}>
            <div className="card shadow-lg border-0 rounded-4" style={{ width: '100%', maxWidth: '450px' }}>
                <div className="card-body p-5">
                    <div className="text-center mb-4">
                        <h2 className="fw-bold text-dark mb-1">Create Account</h2>
                        <p className="text-muted">Join Inventory Intelligence</p>
                    </div>

                    {error && <div className="alert alert-danger rounded-3 p-2 text-center" style={{ fontSize: '0.9rem' }}>{error}</div>}

                    <form onSubmit={handleSignup}>
                        <div className="mb-3">
                            <label className="form-label text-muted fw-semibold small">Full Name</label>
                            <input 
                                type="text" 
                                className="form-control form-control-lg bg-light border-0" 
                                placeholder="John Doe"
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                                required 
                            />
                        </div>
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
                        <div className="row mb-4">
                            <div className="col-6">
                                <label className="form-label text-muted fw-semibold small">Password</label>
                                <input 
                                    type="password" 
                                    className="form-control bg-light border-0" 
                                    placeholder="••••••••"
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    required 
                                />
                            </div>
                            <div className="col-6">
                                <label className="form-label text-muted fw-semibold small">Confirm</label>
                                <input 
                                    type="password" 
                                    className="form-control bg-light border-0" 
                                    placeholder="••••••••"
                                    value={passwordConfirmation}
                                    onChange={(e) => setPasswordConfirmation(e.target.value)}
                                    required 
                                />
                            </div>
                        </div>
                        <button type="submit" className="btn btn-primary btn-lg w-100 rounded-pill shadow-sm mb-3" disabled={loading}>
                            {loading ? <span className="spinner-border spinner-border-sm me-2"></span> : null}
                            Create Account
                        </button>
                    </form>

                    <div className="text-center mt-3">
                        <p className="text-muted small">
                            Already have an account? <Link to="/login" className="text-decoration-none fw-semibold">Sign In</Link>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default Signup;
