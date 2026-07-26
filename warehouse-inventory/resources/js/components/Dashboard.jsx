import React, { useState, useEffect } from 'react';
import axios from 'axios';
import toast, { Toaster } from 'react-hot-toast';

const Dashboard = ({ setAuth }) => {
    const [data, setData] = useState({ products: [], shipments: [], kpis: {} });
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [actionLoading, setActionLoading] = useState(null);
    const [reserveQuantities, setReserveQuantities] = useState({});
    
    // Dark mode state
    const [darkMode, setDarkMode] = useState(
        localStorage.getItem('theme') === 'dark'
    );

    const fetchData = async () => {
        try {
            const response = await axios.get('/api/dashboard');
            setData(response.data);
        } catch (err) {
            setError('Failed to fetch dashboard data.');
        } finally {
            setLoading(false);
        }
    };

    // Auto-refresh data every 5 seconds so we can see shipment status changes live!
    useEffect(() => {
        fetchData();
        const interval = setInterval(fetchData, 5000);
        return () => clearInterval(interval);
    }, []);

    // Effect to persist dark mode choice
    useEffect(() => {
        localStorage.setItem('theme', darkMode ? 'dark' : 'light');
    }, [darkMode]);

    const handleLogout = async () => {
        try {
            await axios.post('/api/logout');
            setAuth(false);
        } catch (err) {
            console.error('Logout failed', err);
        }
    };

    const handleReserve = async (productId, warehouseId) => {
        setActionLoading(`reserve-${productId}-${warehouseId}`);
        const qty = reserveQuantities[`${productId}-${warehouseId}`] || 1;
        try {
            const response = await axios.post('/api/reservations', {
                product_id: productId,
                warehouse_id: warehouseId,
                quantity: parseInt(qty, 10)
            });
            toast.success(response.data.message || 'Inventory reserved successfully!');
            await fetchData();
            setReserveQuantities(prev => ({ ...prev, [`${productId}-${warehouseId}`]: 1 }));
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to reserve inventory');
        } finally {
            setActionLoading(null);
        }
    };

    const handleRelease = async (reservationId) => {
        setActionLoading(`release-${reservationId}`);
        try {
            await axios.delete(`/api/reservations/${reservationId}`);
            await fetchData();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to release reservation');
        } finally {
            setActionLoading(null);
        }
    };

    const handleShip = async (orderId) => {
        setActionLoading(`ship-${orderId}`);
        try {
            await axios.post('/api/shipments', { order_id: orderId });
            await fetchData();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to queue shipment');
        } finally {
            setActionLoading(null);
        }
    };

    const handleShipAll = async () => {
        setActionLoading('ship-all');
        try {
            const response = await axios.post('/api/shipments/all');
            await fetchData();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to queue shipments');
        } finally {
            setActionLoading(null);
        }
    };

    const handlePartialShip = async (reservationId, currentQty) => {
        const qtyStr = window.prompt(`Enter quantity to partially ship (1 to ${currentQty - 1}):`);
        if (!qtyStr) return;
        
        const qty = parseInt(qtyStr, 10);
        if (isNaN(qty) || qty <= 0 || qty >= currentQty) {
            toast.error('Invalid quantity for partial shipment.');
            return;
        }

        setActionLoading(`partial-ship-${reservationId}`);
        try {
            const response = await axios.post(`/api/reservations/${reservationId}/partial-ship`, { quantity: qty });
            toast.success(response.data.message);
            await fetchData();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to process partial shipment');
        } finally {
            setActionLoading(null);
        }
    };

    const handleWebhookSimulate = async (shipmentId, trackingNumber) => {
        if (!trackingNumber || !shipmentId) return;
        setActionLoading(`webhook-${shipmentId}`);
        try {
            const response = await axios.post('/api/webhooks/shipping/delivery', { 
                shipment_id: shipmentId,
                tracking_number: trackingNumber,
                status: 'delivered' 
            });
            
            if (response.data.message.includes('Duplicate')) {
                toast(response.data.message, { icon: '❌' });
            } else {
                toast.success(response.data.message);
            }
            
            await fetchData();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to simulate webhook');
        } finally {
            setActionLoading(null);
        }
    };

    const handleTransfer = async (productId, fromWarehouseId) => {
        const toWarehouseIdStr = prompt('Enter Destination Warehouse ID:');
        if (!toWarehouseIdStr) return;
        const toWarehouseId = parseInt(toWarehouseIdStr, 10);
        if (isNaN(toWarehouseId) || toWarehouseId === fromWarehouseId) {
            toast.error('Invalid destination warehouse ID.');
            return;
        }

        const qtyStr = prompt('Enter quantity to transfer:');
        if (!qtyStr) return;
        const qty = parseInt(qtyStr, 10);
        if (isNaN(qty) || qty <= 0) {
            toast.error('Invalid quantity.');
            return;
        }

        setActionLoading(`transfer-${productId}-${fromWarehouseId}`);
        try {
            const response = await axios.post('/api/inventory/transfer', {
                product_id: productId,
                from_warehouse_id: fromWarehouseId,
                to_warehouse_id: toWarehouseId,
                quantity: qty
            });
            toast.success(response.data.message);
            await fetchData();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Failed to transfer inventory');
        } finally {
            setActionLoading(null);
        }
    };

    const getStatusBadge = (quantity) => {
        if (quantity >= 50) return <span className="badge bg-success rounded-pill px-3 py-2 shadow-sm">In Stock</span>;
        if (quantity > 0) return <span className="badge bg-warning text-dark rounded-pill px-3 py-2 shadow-sm">Low Stock</span>;
        return <span className="badge bg-danger rounded-pill px-3 py-2 shadow-sm">Out of Stock</span>;
    };

    const getShipmentStatusBadge = (status) => {
        switch (status) {
            case 'pending':
                return <span className="badge bg-warning text-dark rounded-pill px-3 shadow-sm">Pending</span>;
            case 'processing':
                return <span className="badge bg-info text-dark rounded-pill px-3 shadow-sm">Processing</span>;
            case 'shipped':
                return <span className="badge bg-success rounded-pill px-3 shadow-sm">Shipped</span>;
            case 'delivered':
                return <span className="badge bg-primary rounded-pill px-3 shadow-sm">Delivered <i className="bi bi-check-circle ms-1"></i></span>;
            case 'failed':
                return <span className="badge bg-danger rounded-pill px-3 shadow-sm">Failed</span>;
            default:
                return <span className="badge bg-secondary rounded-pill px-3 shadow-sm">{status}</span>;
        }
    };

    if (loading) {
        return (
            <div className="d-flex justify-content-center align-items-center vh-100 bg-body">
                <div className="spinner-border text-primary" role="status"></div>
            </div>
        );
    }

    // Determine background for the whole page depending on dark mode
    const pageStyle = darkMode ? { minHeight: '100vh', backgroundColor: '#121212' } : { minHeight: '100vh', background: 'linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%)' };

    return (
        <div className="container-fluid py-4" style={pageStyle} data-bs-theme={darkMode ? 'dark' : 'light'}>
            <Toaster position="top-right" />
            {/* Top Navigation Bar */}
            <div className="container mb-4">
                <div className="d-flex justify-content-between align-items-center bg-body p-3 rounded-4 shadow-sm border border-secondary-subtle">
                    <h4 className="mb-0 fw-bold text-body"><i className="bi bi-box-seam me-2"></i>Inventory Intelligence</h4>
                    <div className="d-flex align-items-center">
                        <button 
                            onClick={() => setDarkMode(!darkMode)}
                            className={`btn btn-outline-${darkMode ? 'light' : 'dark'} rounded-pill px-3 me-3`}
                        >
                            {darkMode ? <i className="bi bi-sun-fill me-2"></i> : <i className="bi bi-moon-fill me-2"></i>}
                            <span className="d-none d-sm-inline">{darkMode ? 'Light Mode' : 'Dark Mode'}</span>
                        </button>
                        <button onClick={handleLogout} className="btn btn-outline-danger rounded-pill px-4">Logout</button>
                    </div>
                </div>
            </div>

            <div className="container">
                {error && <div className="alert alert-danger">{error}</div>}

                {/* KPI Cards */}
                <div className="row mb-4 justify-content-center">
                    <div className="col-md-4 mb-4">
                        <div className="card border-0 shadow-sm rounded-4 h-100 bg-body">
                            <div className="card-body p-4 border border-secondary-subtle rounded-top-4">
                                <h6 className="text-uppercase text-body-secondary fw-bold mb-2">Total Products</h6>
                                <h2 className="display-5 fw-bold text-primary mb-0">{data.kpis.total_products || 0}</h2>
                            </div>
                            <div className="card-footer bg-primary border-0 p-1 rounded-bottom-4"></div>
                        </div>
                    </div>
                    <div className="col-md-4 mb-4">
                        <div className="card border-0 shadow-sm rounded-4 h-100 bg-body">
                            <div className="card-body p-4 border border-secondary-subtle rounded-top-4">
                                <h6 className="text-uppercase text-body-secondary fw-bold mb-2">Active Reservations</h6>
                                <h2 className="display-5 fw-bold text-success mb-0">{data.kpis.active_reservations || 0}</h2>
                            </div>
                            <div className="card-footer bg-success border-0 p-1 rounded-bottom-4"></div>
                        </div>
                    </div>
                    <div className="col-md-4 mb-4">
                        <div className="card border-0 shadow-sm rounded-4 h-100 bg-body">
                            <div className="card-body p-4 border border-secondary-subtle rounded-top-4">
                                <h6 className="text-uppercase text-body-secondary fw-bold mb-2">Low Stock Alerts</h6>
                                <h2 className="display-5 fw-bold text-danger mb-0">{data.kpis.low_stock_alerts || 0}</h2>
                            </div>
                            <div className="card-footer bg-danger border-0 p-1 rounded-bottom-4"></div>
                        </div>
                    </div>
                </div>

                {/* Data Tables */}
                <div className="row">
                    <div className="col-lg-8 mb-4">
                        <div className="card shadow-sm rounded-4 overflow-hidden h-100 border border-secondary-subtle bg-body">
                            <div className="card-header bg-transparent border-bottom py-3 px-4">
                                <h5 className="mb-0 fw-bold text-body">Live Inventory</h5>
                            </div>
                            <div className="card-body p-0">
                                <div className="table-responsive" style={{ maxHeight: '400px', overflowY: 'auto' }}>
                                    <table className="table table-hover align-middle mb-0 text-body">
                                        <thead className="bg-body-secondary text-body-secondary sticky-top">
                                            <tr>
                                                <th className="px-4 py-3 border-0 fw-semibold">SKU / Product</th>
                                                <th className="py-3 border-0 fw-semibold">Warehouse</th>
                                                <th className="py-3 border-0 fw-semibold">Stock (Avail / Res)</th>
                                                <th className="py-3 border-0 fw-semibold text-end px-4">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {(Array.isArray(data?.products) ? data.products : []).flatMap(product => 
                                                (Array.isArray(product?.inventories) ? product.inventories : []).map(inv => {
                                                    const available = inv.total_quantity - inv.reserved_quantity;
                                                    const key = `inv-${product.id}-${inv.warehouse_id}`;
                                                    const currentInputQty = reserveQuantities[`${product.id}-${inv.warehouse_id}`] || 1;
                                                    
                                                    return (
                                                        <tr key={key}>
                                                            <td className="px-4 py-3 border-secondary-subtle">
                                                                <div className="fw-bold text-body">{product.name}</div>
                                                                <div className="text-body-secondary font-monospace small">{product.sku}</div>
                                                            </td>
                                                            <td className="py-3 border-secondary-subtle">{inv.warehouse?.name || `WH-${inv.warehouse_id}`}</td>
                                                            <td className="py-3 border-secondary-subtle">
                                                                <div className="d-flex align-items-center mb-1">
                                                                    <span className="fw-bold me-2">{available}</span> 
                                                                    <span className="text-body-secondary small">/ {inv.reserved_quantity} res</span>
                                                                </div>
                                                                {getStatusBadge(available)}
                                                            </td>
                                                            <td className="py-3 text-end px-4 border-secondary-subtle">
                                                                <div className="d-flex align-items-center justify-content-end gap-2">
                                                                    <input 
                                                                        type="number" 
                                                                        min="1" 
                                                                        max={available}
                                                                        className="form-control form-control-sm text-center" 
                                                                        style={{ width: '60px' }}
                                                                        value={currentInputQty}
                                                                        onChange={(e) => setReserveQuantities({ ...reserveQuantities, [`${product.id}-${inv.warehouse_id}`]: e.target.value })}
                                                                    />
                                                                    <button 
                                                                        className="btn btn-sm btn-primary rounded-pill shadow-sm px-3"
                                                                        onClick={() => handleReserve(product.id, inv.warehouse_id)}
                                                                        disabled={available < 1 || currentInputQty > available || actionLoading === `reserve-${product.id}-${inv.warehouse_id}`}
                                                                    >
                                                                        {actionLoading === `reserve-${product.id}-${inv.warehouse_id}` ? 
                                                                            <span className="spinner-border spinner-border-sm me-1"></span> : 'Reserve'}
                                                                    </button>
                                                                    <button 
                                                                        className="btn btn-sm btn-outline-secondary rounded-pill shadow-sm px-3"
                                                                        onClick={() => handleTransfer(product.id, inv.warehouse_id)}
                                                                        disabled={available < 1 || actionLoading === `transfer-${product.id}-${inv.warehouse_id}`}
                                                                        title="Transfer Stock"
                                                                    >
                                                                        {actionLoading === `transfer-${product.id}-${inv.warehouse_id}` ? 
                                                                            <span className="spinner-border spinner-border-sm me-1"></span> : <i className="bi bi-arrow-left-right me-1"></i>} Transfer
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    );
                                                })
                                            )}
                                            {(!data?.products || data.products.length === 0) && (
                                                <tr><td colSpan="4" className="text-center py-4 text-body-secondary border-secondary-subtle">No products found.</td></tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="col-lg-4 mb-4">
                        <div className="card shadow-sm rounded-4 overflow-hidden h-100 border border-secondary-subtle bg-body">
                            <div className="card-header bg-transparent border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                                <h5 className="mb-0 fw-bold text-body">Active Reservations</h5>
                                <button 
                                    className="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm fw-bold"
                                    onClick={handleShipAll}
                                    disabled={actionLoading === 'ship-all' || (Array.isArray(data?.products) ? data.products : []).flatMap(p => p.reservations || []).length === 0}
                                >
                                    {actionLoading === 'ship-all' ? <span className="spinner-border spinner-border-sm me-1"></span> : 'Ship All'}
                                </button>
                            </div>
                            <div className="card-body p-0 bg-body" style={{ maxHeight: '400px', overflowY: 'auto' }}>
                                <ul className="list-group list-group-flush bg-body">
                                    {(Array.isArray(data?.products) ? data.products : []).flatMap(p => (p.reservations || []).map(r => ({...r, productName: p.name, productSku: p.sku}))).map(res => (
                                        <li key={res.id} className="list-group-item p-4 bg-transparent border-secondary-subtle">
                                            <div className="d-flex justify-content-between align-items-start mb-2">
                                                <div>
                                                    <h6 className="mb-1 fw-bold text-body">Order #{res.order_id}</h6>
                                                    <p className="mb-1 fw-semibold text-body">{res.productName} <span className="text-body-secondary small">({res.productSku})</span></p>
                                                    <p className="mb-0 text-body-secondary small">
                                                        <i className="bi bi-building me-1"></i> {res.warehouse?.name || `WH-${res.warehouse_id}`} &bull; Qty: {res.quantity}
                                                    </p>
                                                </div>
                                                <span className={`badge border text-body ${darkMode ? 'border-secondary' : 'bg-light'}`}>Active</span>
                                            </div>
                                            <div className="d-flex gap-2 mt-3 flex-wrap">
                                                <button 
                                                    className="btn btn-sm btn-primary flex-grow-1 fw-bold rounded-pill shadow-sm"
                                                    onClick={() => handleShip(res.order_id)}
                                                    disabled={actionLoading === `ship-${res.order_id}`}
                                                >
                                                    {actionLoading === `ship-${res.order_id}` ? <span className="spinner-border spinner-border-sm me-1"></span> : 'Ship Full'}
                                                </button>
                                                {res.quantity > 1 && (
                                                    <button 
                                                        className="btn btn-sm btn-outline-info flex-grow-1 fw-bold rounded-pill"
                                                        onClick={() => handlePartialShip(res.id, res.quantity)}
                                                        disabled={actionLoading === `partial-ship-${res.id}`}
                                                        title="Ship only a portion of the reserved items"
                                                    >
                                                        {actionLoading === `partial-ship-${res.id}` ? <span className="spinner-border spinner-border-sm me-1"></span> : 'Partial Ship'}
                                                    </button>
                                                )}
                                                <button 
                                                    className="btn btn-sm btn-outline-danger fw-bold rounded-pill px-3"
                                                    onClick={() => handleRelease(res.id)}
                                                    disabled={actionLoading === `release-${res.id}`}
                                                >
                                                    {actionLoading === `release-${res.id}` ? <span className="spinner-border spinner-border-sm"></span> : 'Cancel'}
                                                </button>
                                            </div>
                                        </li>
                                    ))}
                                    {(Array.isArray(data?.products) ? data.products : []).flatMap(p => p.reservations || []).length === 0 && (
                                        <li className="list-group-item p-4 text-center text-body-secondary bg-transparent border-secondary-subtle">
                                            No active reservations.
                                        </li>
                                    )}
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Shipments Tracker Section */}
                <div className="row mb-5">
                    <div className="col-12">
                        <div className="card shadow-sm rounded-4 overflow-hidden border border-secondary-subtle bg-body">
                            <div className="card-header bg-transparent border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 className="mb-0 fw-bold text-body">Shipments Tracker</h5>
                                    <p className="mb-0 text-body-secondary small mt-1">Live tracking of dispatched orders</p>
                                </div>
                                <span className={`badge border text-body px-3 py-2 rounded-pill shadow-sm ${darkMode ? 'border-secondary' : 'bg-light'}`}>
                                    Auto-updating every 5s
                                </span>
                            </div>
                            <div className="card-body p-0">
                                <div className="table-responsive">
                                    <table className="table table-hover align-middle mb-0 text-body">
                                        <thead className="bg-body-secondary text-body-secondary">
                                            <tr>
                                                <th className="px-4 py-3 border-0 fw-semibold">Shipment ID</th>
                                                <th className="py-3 border-0 fw-semibold">Order ID</th>
                                                <th className="py-3 border-0 fw-semibold">Status</th>
                                                <th className="py-3 border-0 fw-semibold">Carrier</th>
                                                <th className="py-3 border-0 fw-semibold">Tracking #</th>
                                                <th className="px-4 py-3 border-0 fw-semibold text-end">Last Updated</th>
                                                <th className="px-4 py-3 border-0 fw-semibold text-center">Webhook Test</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {(Array.isArray(data?.shipments) ? data.shipments : []).map(shipment => (
                                                <tr key={shipment.id}>
                                                    <td className="px-4 py-3 fw-bold text-body border-secondary-subtle">#{shipment.id}</td>
                                                    <td className="py-3 border-secondary-subtle">Order #{shipment.order_id}</td>
                                                    <td className="py-3 border-secondary-subtle">
                                                        {getShipmentStatusBadge(shipment.status)}
                                                    </td>
                                                    <td className="py-3 fw-semibold border-secondary-subtle">{shipment.carrier || '--'}</td>
                                                    <td className="py-3 font-monospace text-body-secondary border-secondary-subtle">{shipment.tracking_number || 'Pending Assignment'}</td>
                                                    <td className="px-4 py-3 text-end text-body-secondary small border-secondary-subtle">
                                                        {new Date(shipment.updated_at).toLocaleString()}
                                                    </td>
                                                    <td className="px-4 py-3 text-center border-secondary-subtle">
                                                        {(shipment.status === 'shipped' || shipment.status === 'delivered') && (
                                                            <button 
                                                                className="btn btn-sm btn-outline-info rounded-pill"
                                                                onClick={() => handleWebhookSimulate(shipment.id, shipment.tracking_number)}
                                                                disabled={actionLoading === `webhook-${shipment.id}`}
                                                                title="Simulate Delivery / Duplicate Webhook"
                                                            >
                                                                {actionLoading === `webhook-${shipment.id}` ? '...' : 'Simulate Delivery'}
                                                            </button>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                            {(!data.shipments || data.shipments.length === 0) && (
                                                <tr>
                                                    <td colSpan="7" className="text-center py-5 text-body-secondary border-secondary-subtle">
                                                        <i className="bi bi-box-seam display-4 d-block mb-3 text-body-secondary opacity-50"></i>
                                                        No shipments found.
                                                    </td>
                                                </tr>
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
