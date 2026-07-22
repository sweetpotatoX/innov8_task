import React, { useState, useEffect } from 'react';

const Dashboard = () => {
    const [products, setProducts] = useState([]);
    const [loading, setLoading] = useState(true);

    // Mock data for initial premium UI demonstration
    useEffect(() => {
        setTimeout(() => {
            setProducts([
                { id: 1, name: 'Quantum Processor X1', sku: 'QPX1-001', stock: 150, price: '$499.99', status: 'In Stock' },
                { id: 2, name: 'Neural Link Module', sku: 'NLM-204', stock: 12, price: '$1299.00', status: 'Low Stock' },
                { id: 3, name: 'Holographic Display', sku: 'HD-1080', stock: 0, price: '$899.50', status: 'Out of Stock' },
                { id: 4, name: 'Mecha Servo Actuator', sku: 'MSA-99X', stock: 340, price: '$45.00', status: 'In Stock' },
            ]);
            setLoading(false);
        }, 800);
    }, []);

    const getStatusBadge = (status) => {
        switch (status) {
            case 'In Stock': return <span className="badge bg-success rounded-pill px-3 py-2 shadow-sm">{status}</span>;
            case 'Low Stock': return <span className="badge bg-warning text-dark rounded-pill px-3 py-2 shadow-sm">{status}</span>;
            case 'Out of Stock': return <span className="badge bg-danger rounded-pill px-3 py-2 shadow-sm">{status}</span>;
            default: return <span className="badge bg-secondary rounded-pill px-3 py-2">{status}</span>;
        }
    };

    return (
        <div className="container-fluid py-5" style={{ minHeight: '100vh', background: 'linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%)' }}>
            <div className="container">
                <div className="row mb-5">
                    <div className="col-12 text-center">
                        <h1 className="display-4 fw-bold text-dark mb-3" style={{ letterSpacing: '-1px' }}>Inventory Intelligence</h1>
                        <p className="lead text-muted">Real-time tracking and reservation engine.</p>
                    </div>
                </div>

                {/* KPI Cards */}
                <div className="row mb-5 justify-content-center">
                    <div className="col-md-4 mb-4">
                        <div className="card border-0 shadow-lg rounded-4 overflow-hidden h-100" style={{ transition: 'transform 0.3s ease', cursor: 'pointer' }} onMouseEnter={(e) => e.currentTarget.style.transform = 'translateY(-10px)'} onMouseLeave={(e) => e.currentTarget.style.transform = 'none'}>
                            <div className="card-body p-4 bg-white">
                                <h6 className="text-uppercase text-muted fw-bold mb-2">Total Products</h6>
                                <h2 className="display-5 fw-bold text-primary mb-0">1,204</h2>
                            </div>
                            <div className="card-footer bg-primary border-0 p-1"></div>
                        </div>
                    </div>
                    <div className="col-md-4 mb-4">
                        <div className="card border-0 shadow-lg rounded-4 overflow-hidden h-100" style={{ transition: 'transform 0.3s ease', cursor: 'pointer' }} onMouseEnter={(e) => e.currentTarget.style.transform = 'translateY(-10px)'} onMouseLeave={(e) => e.currentTarget.style.transform = 'none'}>
                            <div className="card-body p-4 bg-white">
                                <h6 className="text-uppercase text-muted fw-bold mb-2">Active Reservations</h6>
                                <h2 className="display-5 fw-bold text-success mb-0">84</h2>
                            </div>
                            <div className="card-footer bg-success border-0 p-1"></div>
                        </div>
                    </div>
                    <div className="col-md-4 mb-4">
                        <div className="card border-0 shadow-lg rounded-4 overflow-hidden h-100" style={{ transition: 'transform 0.3s ease', cursor: 'pointer' }} onMouseEnter={(e) => e.currentTarget.style.transform = 'translateY(-10px)'} onMouseLeave={(e) => e.currentTarget.style.transform = 'none'}>
                            <div className="card-body p-4 bg-white">
                                <h6 className="text-uppercase text-muted fw-bold mb-2">Low Stock Alerts</h6>
                                <h2 className="display-5 fw-bold text-danger mb-0">12</h2>
                            </div>
                            <div className="card-footer bg-danger border-0 p-1"></div>
                        </div>
                    </div>
                </div>

                {/* Data Table */}
                <div className="row">
                    <div className="col-12">
                        <div className="card border-0 shadow-lg rounded-4 overflow-hidden">
                            <div className="card-header bg-white border-0 py-4 px-4 d-flex justify-content-between align-items-center">
                                <h4 className="mb-0 fw-bold text-dark">Live Inventory</h4>
                                <button className="btn btn-dark rounded-pill px-4 shadow-sm">
                                    <i className="bi bi-plus-lg me-2"></i> Add Item
                                </button>
                            </div>
                            <div className="card-body p-0">
                                <div className="table-responsive">
                                    <table className="table table-hover align-middle mb-0">
                                        <thead className="bg-light text-muted">
                                            <tr>
                                                <th className="px-4 py-3 border-0 fw-semibold">SKU</th>
                                                <th className="py-3 border-0 fw-semibold">Product Name</th>
                                                <th className="py-3 border-0 fw-semibold">Price</th>
                                                <th className="py-3 border-0 fw-semibold">Stock Level</th>
                                                <th className="py-3 border-0 fw-semibold text-end px-4">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {loading ? (
                                                <tr>
                                                    <td colSpan="5" className="text-center py-5">
                                                        <div className="spinner-border text-primary" role="status">
                                                            <span className="visually-hidden">Loading...</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ) : (
                                                products.map(product => (
                                                    <tr key={product.id} style={{ transition: 'background-color 0.2s' }}>
                                                        <td className="px-4 py-3"><span className="text-muted font-monospace">{product.sku}</span></td>
                                                        <td className="py-3 fw-bold text-dark">{product.name}</td>
                                                        <td className="py-3">{product.price}</td>
                                                        <td className="py-3">
                                                            <div className="d-flex align-items-center">
                                                                <span className="fw-bold me-2">{product.stock}</span>
                                                                {product.stock > 0 && product.stock < 20 && (
                                                                    <div className="progress flex-grow-1" style={{ height: '6px' }}>
                                                                        <div className="progress-bar bg-warning" role="progressbar" style={{ width: `${(product.stock/50)*100}%` }}></div>
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </td>
                                                        <td className="py-3 text-end px-4">{getStatusBadge(product.status)}</td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default Dashboard;
