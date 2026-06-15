import { Routes, Route, Navigate } from 'react-router-dom';
import Login from './pages/Login';
import ForexLayout from './components/Layout/ForexLayout';
import Dashboard from './pages/Dashboard';
import Orders from './pages/Orders';
import FundFlow from './pages/FundFlow';
import Wallet from './pages/Wallet';
import Withdraw from './pages/Withdraw';
import ApiCredentials from './pages/ApiCredentials';
import ChangePassword from './pages/ChangePassword';

function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/" element={<ForexLayout />}>
        <Route index element={<Navigate to="/dashboard" replace />} />
        <Route path="dashboard" element={<Dashboard />} />
        <Route path="orders" element={<Orders />} />
        <Route path="fund-flow" element={<FundFlow />} />
        <Route path="wallet" element={<Wallet />} />
        <Route path="withdraw" element={<Withdraw />} />
        <Route path="api-credentials" element={<ApiCredentials />} />
        <Route path="change-password" element={<ChangePassword />} />
      </Route>
    </Routes>
  );
}

export default App;
