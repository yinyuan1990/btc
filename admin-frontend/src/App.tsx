import { Routes, Route, Navigate } from 'react-router-dom';
import Login from './pages/Login';
import Register from './pages/Register';
import Dashboard from './pages/Dashboard';
import OrderList from './pages/Order/List';
import OrderDetail from './pages/Order/Detail';
import ListingList from './pages/Order/ListingList';
import ProofReview from './pages/Proof/Review';
import MerchantList from './pages/Merchant/List';
import ArbitrationList from './pages/Arbitration/List';
import WithdrawList from './pages/Withdraw/List';
import DepositRecords from './pages/DepositAudit/DepositRecords';
import WithdrawalRecords from './pages/DepositAudit/WithdrawalRecords';
import CryptoWithdrawList from './pages/CryptoWithdraw/List';
import ProfitShareConfig from './pages/ProfitShare/Config';
import ProfitShareSettingsConfig from './pages/Config/ProfitShare';
import PaymentAccountList from './pages/PaymentAccount/List';
import UserList from './pages/User/List';
import UserDetail from './pages/User/Detail';
import KYCPending from './pages/KYC/Pending';
import DepositConfig from './pages/Config/Deposit';
import RateConfig from './pages/Config/RateConfig';
import OrderConfig from './pages/Config/Order';
import FeeConfig from './pages/Config/Fee';
import ConfigHistory from './pages/Config/History';
import ConfigGuide from './pages/Config/Guide';
import GuideFileConfig from './pages/Config/GuideFile';
import CustomerServiceConfig from './pages/Config/CustomerService';
import EmailTest from './pages/Config/EmailTest';
import SmsConfig from './pages/Config/SmsConfig';
import LogList from './pages/Log/List';
import LogDetail from './pages/Log/Detail';
import ContractTransactions from './pages/Contract/Transactions';
import AssetAudit from './pages/Contract/AssetAudit';
import TrxGuide from './pages/Contract/TrxGuide';
import WalletManage from './pages/Contract/WalletManage';
import SecurityPage from './pages/Contract/Security';
import TradeStats from './pages/Stats/Trade';
import CustomerService from './pages/CustomerService';
import CustomerServiceTickets from './pages/CustomerService/Tickets';
import BMemberAccountList from './pages/BMember/AccountList';
import BMemberAccountDetail from './pages/BMember/AccountDetail';
import BMemberDepositList from './pages/BMember/DepositList';
import BMemberWithdrawalList from './pages/BMember/WithdrawalList';
import AgentList from './pages/Agent/List';
import CommissionConfig from './pages/Agent/CommissionConfig';
import WithdrawalReview from './pages/Agent/WithdrawalReview';
import BMerchantList from './pages/BMerchant/List';
import ForexPlatformList from './pages/ForexPlatform/List';
import ForexReconciliation from './pages/ForexPlatform/Reconciliation';
import ForexWithdrawAudit from './pages/ForexPlatform/WithdrawAudit';
import TransferFailures from './pages/Order/TransferFailures';
import SubAdminList from './pages/SubAdmin/List';
import FinanceProfitList from './pages/Finance/ProfitList';
import FundFlow from './pages/Finance/FundFlow';
import GaCommission from './pages/Finance/GaCommission';
import AdminLayout from './components/Layout/AdminLayout';
import './App.css';

function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route path="/" element={<AdminLayout />}>
        <Route index element={<Navigate to="/dashboard" replace />} />
        <Route path="dashboard" element={<Dashboard />} />
        <Route path="user">
          <Route index element={<UserList />} />
          <Route path=":id" element={<UserDetail />} />
        </Route>
        <Route path="kyc/pending" element={<KYCPending />} />
        <Route path="order">
          <Route index element={<OrderList />} />
          <Route path="listing" element={<ListingList />} />
          <Route path="transfer-failures" element={<TransferFailures />} />
          <Route path=":id" element={<OrderDetail />} />
        </Route>
        <Route path="proof/review" element={<ProofReview />} />
        <Route path="merchant" element={<MerchantList />} />
        <Route path="arbitration" element={<ArbitrationList />} />
        <Route path="withdraw" element={<WithdrawList />} />
        <Route path="deposit-audit/deposits" element={<DepositRecords />} />
        <Route path="deposit-audit/withdrawals" element={<WithdrawalRecords />} />
        <Route path="crypto-withdraw/list" element={<CryptoWithdrawList />} />
          <Route path="config">
          <Route path="deposit" element={<DepositConfig />} />
          <Route path="rate" element={<RateConfig />} />
          <Route path="order" element={<OrderConfig />} />
          <Route path="fee" element={<FeeConfig />} />
          <Route path="profit" element={<ProfitShareConfig />} />
          <Route path="profit-share" element={<ProfitShareSettingsConfig />} />
          <Route path="customer-service" element={<CustomerServiceConfig />} />
          <Route path="email-test" element={<EmailTest />} />
          <Route path="sms" element={<SmsConfig />} />
          <Route path="history" element={<ConfigHistory />} />
          <Route path="guide" element={<ConfigGuide />} />
          <Route path="guide-file" element={<GuideFileConfig />} />
        </Route>
        <Route path="payment-account" element={<PaymentAccountList />} />
        <Route path="log">
          <Route index element={<LogList />} />
          <Route path=":id" element={<LogDetail />} />
        </Route>
        <Route path="contract">
          <Route path="transactions" element={<ContractTransactions />} />
          <Route path="asset-audit" element={<AssetAudit />} />
          <Route path="trx-guide" element={<TrxGuide />} />
          <Route path="wallet" element={<WalletManage />} />
          <Route path="security" element={<SecurityPage />} />
        </Route>
        <Route path="stats">
          <Route path="trade" element={<TradeStats />} />
        </Route>
        <Route path="customer-service">
          <Route index element={<CustomerService />} />
          <Route path="tickets" element={<CustomerServiceTickets />} />
        </Route>
        <Route path="bmember">
          <Route path="accounts" element={<BMemberAccountList />} />
          <Route path="accounts/:id" element={<BMemberAccountDetail />} />
          <Route path="deposits" element={<BMemberDepositList />} />
          <Route path="withdrawals" element={<BMemberWithdrawalList />} />
        </Route>
        <Route path="agent">
          <Route path="list" element={<AgentList />} />
          <Route path="commission-config" element={<CommissionConfig />} />
          <Route path="withdrawal-review" element={<WithdrawalReview />} />
        </Route>
        <Route path="bmerchant">
          <Route path="list" element={<BMerchantList />} />
        </Route>
        <Route path="forex-platform">
          <Route path="list" element={<ForexPlatformList />} />
          <Route path="reconciliation" element={<ForexReconciliation />} />
          <Route path="withdraw-audit" element={<ForexWithdrawAudit />} />
        </Route>
        <Route path="finance">
          <Route path="profit" element={<FinanceProfitList />} />
          <Route path="fund-flow" element={<FundFlow />} />
          <Route path="ga-commission" element={<GaCommission />} />
        </Route>
        <Route path="sub-admin" element={<SubAdminList />} />
      </Route>
    </Routes>
  );
}

export default App;
