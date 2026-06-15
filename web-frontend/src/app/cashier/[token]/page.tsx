'use client';

import { useEffect, useState, useCallback } from 'react';
import { useParams } from 'next/navigation';
import axios from 'axios';

const API_BASE = '/api';

function copyText(text: string) {
  if (navigator.clipboard?.writeText) {
    navigator.clipboard.writeText(text).then(() => alert('已复制')).catch(() => fallbackCopy(text));
  } else {
    fallbackCopy(text);
  }
}
function fallbackCopy(text: string) {
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.style.cssText = 'position:fixed;left:-9999px;top:0';
  document.body.appendChild(ta);
  ta.focus();
  ta.select();
  try { document.execCommand('copy'); alert('已复制'); } catch { alert('复制失败，请长按手动复制'); }
  document.body.removeChild(ta);
}

const PAY_TYPE_NAMES: Record<string, string> = {
  bank: '银行卡', bank_card: '银行卡', alipay: '支付宝', wechat: '微信',
};

const STATUS_CONFIG: Record<number, { label: string; color: string; bg: string }> = {
  0: { label: '匹配中...', color: '#d48806', bg: '#fff7e6' },
  1: { label: '待付款', color: '#1890ff', bg: '#e6f7ff' },
  2: { label: '已付款，等待放币', color: '#52c41a', bg: '#f6ffed' },
  3: { label: '交易完成', color: '#389e0d', bg: '#f6ffed' },
  4: { label: '已取消', color: '#ff4d4f', bg: '#fff2f0' },
  5: { label: '仲裁中', color: '#fa541c', bg: '#fff2e8' },
};

interface OrderData {
  order_no: string;
  order_type: number;
  status: number;
  status_text: string;
  usdt_amount: string;
  cny_amount: string;
  price: string;
  pay_type: string;
  timeout_at: string | null;
  created_at: string | null;
  completed_at: string | null;
  buyer_name?: string;
  merchant_real_name?: string;
  payment_methods?: {
    type: string;
    account_name: string;
    account_no: string;
    bank_name: string;
    qr_code: string;
  }[];
  seller_info?: {
    name: string;
    account: string;
    bank?: string;
    qr_code?: string;
  };
  payment_proof?: string;
}

function Countdown({ timeoutAt }: { timeoutAt: string }) {
  const [left, setLeft] = useState('');
  useEffect(() => {
    const update = () => {
      const diff = new Date(timeoutAt).getTime() - Date.now();
      if (diff <= 0) { setLeft('已超时'); return; }
      const m = Math.floor(diff / 60000);
      const s = Math.floor((diff % 60000) / 1000);
      setLeft(`${m}:${s.toString().padStart(2, '0')}`);
    };
    update();
    const t = setInterval(update, 1000);
    return () => clearInterval(t);
  }, [timeoutAt]);
  return <span style={{ fontFamily: 'monospace', fontSize: 20, fontWeight: 700, color: '#ff4d4f' }}>{left}</span>;
}

export default function CashierPage() {
  const params = useParams();
  const token = params.token as string;

  const [order, setOrder] = useState<OrderData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [confirming, setConfirming] = useState(false);
  const [confirmDone, setConfirmDone] = useState(false);
  const [uploadingProof, setUploadingProof] = useState(false);
  const [proofUrl, setProofUrl] = useState('');

  const fetchOrder = useCallback(async () => {
    try {
      const res = await axios.get(`${API_BASE}/forex/cashier/${encodeURIComponent(token)}`);
      if (res.data.code === 0) {
        setOrder(res.data.data);
        if (res.data.data.payment_proof) {
          setProofUrl(res.data.data.payment_proof);
        }
      } else {
        setError(res.data.message || '获取订单失败');
      }
    } catch (e: any) {
      setError(e?.response?.data?.message || '网络错误，请稍后重试');
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    fetchOrder();
    const interval = setInterval(fetchOrder, 8000);
    return () => clearInterval(interval);
  }, [fetchOrder]);

  const handleUploadProof = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      alert('文件不能超过5MB');
      return;
    }
    setUploadingProof(true);
    try {
      const formData = new FormData();
      formData.append('file', file);
      const res = await axios.post(`${API_BASE}/forex/cashier/${encodeURIComponent(token)}/upload`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      if (res.data?.data?.url) {
        setProofUrl(res.data.data.url);
      } else if (res.data?.url) {
        setProofUrl(res.data.url);
      }
    } catch {
      alert('上传失败，请重试');
    } finally {
      setUploadingProof(false);
    }
  };

  const handleConfirmPaid = async () => {
    setConfirming(true);
    try {
      const res = await axios.post(`${API_BASE}/forex/cashier/${encodeURIComponent(token)}/confirm-paid`, {
        payment_proof: proofUrl || '',
      });
      if (res.data.code === 0) {
        setConfirmDone(true);
        fetchOrder();
      } else {
        alert(res.data.message || '确认失败');
      }
    } catch (e: any) {
      alert(e?.response?.data?.message || '操作失败');
    } finally {
      setConfirming(false);
    }
  };

  if (loading) {
    return (
      <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#f5f5f5' }}>
        <div style={{ textAlign: 'center' }}>
          <div style={{ width: 40, height: 40, border: '3px solid #1890ff', borderTopColor: 'transparent', borderRadius: '50%', animation: 'spin 0.8s linear infinite', margin: '0 auto 16px' }} />
          <div style={{ color: '#666' }}>加载中...</div>
        </div>
        <style>{`@keyframes spin { to { transform: rotate(360deg); } }`}</style>
      </div>
    );
  }

  if (error) {
    return (
      <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#f5f5f5', padding: 20 }}>
        <div style={{ background: '#fff', borderRadius: 12, padding: 32, textAlign: 'center', maxWidth: 400, width: '100%', boxShadow: '0 2px 8px rgba(0,0,0,0.1)' }}>
          <div style={{ fontSize: 48, marginBottom: 16 }}>⚠️</div>
          <div style={{ fontSize: 16, color: '#ff4d4f', fontWeight: 600 }}>{error}</div>
          <div style={{ marginTop: 12, color: '#999', fontSize: 14 }}>如有问题请联系客服</div>
        </div>
      </div>
    );
  }

  if (!order) return null;

  const sc = STATUS_CONFIG[order.status] || { label: order.status_text, color: '#666', bg: '#f5f5f5' };
  const isBuy = order.order_type === 1;
  const canPay = isBuy && order.status === 1;
  const showPaymentInfo = isBuy && order.payment_methods && order.payment_methods.length > 0 && [1, 2].includes(order.status);
  const showSellerInfo = !isBuy && order.seller_info && [1, 2].includes(order.status);

  return (
    <div style={{ minHeight: '100vh', background: '#f5f5f5', fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif' }}>
      {/* Header */}
      <div style={{ background: isBuy ? 'linear-gradient(135deg, #1890ff 0%, #096dd9 100%)' : 'linear-gradient(135deg, #52c41a 0%, #389e0d 100%)', color: '#fff', padding: '20px 16px', textAlign: 'center' }}>
        <div style={{ fontSize: 18, fontWeight: 700 }}>{isBuy ? '买入 USDT' : '卖出 USDT'}</div>
        <div style={{ fontSize: 13, opacity: 0.8, marginTop: 4 }}>订单号: {order.order_no}</div>
      </div>

      {/* Status */}
      <div style={{ margin: '12px 16px', background: sc.bg, borderRadius: 12, padding: 16, textAlign: 'center' }}>
        <div style={{ fontSize: 18, fontWeight: 700, color: sc.color }}>{sc.label}</div>
        {order.status === 1 && order.timeout_at && (
          <div style={{ marginTop: 8 }}>
            <div style={{ fontSize: 12, color: '#999' }}>剩余付款时间</div>
            <Countdown timeoutAt={order.timeout_at} />
          </div>
        )}
        {order.status === 1 && !isBuy && (
          <div style={{ fontSize: 13, color: '#1890ff', marginTop: 4 }}>等待承兑商付款到您的收款账户</div>
        )}
        {order.status === 2 && isBuy && (
          <div style={{ fontSize: 13, color: '#52c41a', marginTop: 4 }}>您已确认付款，请耐心等待承兑商确认放币</div>
        )}
        {order.status === 2 && !isBuy && (
          <div style={{ fontSize: 13, color: '#52c41a', marginTop: 4 }}>承兑商已付款，等待确认完成</div>
        )}
        {order.status === 3 && (
          <div style={{ fontSize: 13, color: '#389e0d', marginTop: 4 }}>{isBuy ? '交易已完成，USDT已到账' : '交易已完成'}</div>
        )}
      </div>

      {/* Amount */}
      <div style={{ margin: '0 16px', background: '#fff', borderRadius: 12, padding: 16, boxShadow: '0 1px 3px rgba(0,0,0,0.06)' }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 12 }}>
          <span style={{ color: '#999', fontSize: 14 }}>{isBuy ? '购买数量' : '卖出数量'}</span>
          <span style={{ fontSize: 18, fontWeight: 700, color: isBuy ? '#1890ff' : '#52c41a' }}>{order.usdt_amount} USDT</span>
        </div>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 }}>
          <span style={{ color: '#999', fontSize: 14 }}>{isBuy ? '应付金额' : '应收金额'}</span>
          <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
            <span style={{ fontSize: 22, fontWeight: 700, color: isBuy ? '#ff4d4f' : '#52c41a' }}>¥{order.cny_amount}</span>
            <button onClick={() => copyText(order.cny_amount)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
          </div>
        </div>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8 }}>
          <span style={{ color: '#999', fontSize: 14 }}>汇率</span>
          <span style={{ fontSize: 14, color: '#333' }}>¥{order.price}</span>
        </div>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8 }}>
          <span style={{ color: '#999', fontSize: 14 }}>支付方式</span>
          <span style={{ fontSize: 14, color: '#333' }}>{PAY_TYPE_NAMES[order.pay_type] || order.pay_type}</span>
        </div>
        {isBuy && (order.buyer_name || order.merchant_real_name) && (
          <>
            {order.buyer_name && (
              <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8 }}>
                <span style={{ color: '#999', fontSize: 14 }}>付款人</span>
                <span style={{ fontSize: 14, color: '#333', fontWeight: 600 }}>{order.buyer_name}</span>
              </div>
            )}
            {order.merchant_real_name && (
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <span style={{ color: '#999', fontSize: 14 }}>收款人</span>
                <span style={{ fontSize: 14, color: '#333', fontWeight: 600 }}>{order.merchant_real_name}</span>
              </div>
            )}
          </>
        )}
        {!isBuy && (order.merchant_real_name || order.seller_info?.name) && (
          <>
            {order.merchant_real_name && (
              <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8 }}>
                <span style={{ color: '#999', fontSize: 14 }}>付款人</span>
                <span style={{ fontSize: 14, color: '#333', fontWeight: 600 }}>{order.merchant_real_name}</span>
              </div>
            )}
            {order.seller_info?.name && (
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <span style={{ color: '#999', fontSize: 14 }}>收款人</span>
                <span style={{ fontSize: 14, color: '#333', fontWeight: 600 }}>{order.seller_info.name}</span>
              </div>
            )}
          </>
        )}
      </div>

      {/* Payment Info */}
      {showPaymentInfo && (
        <div style={{ margin: '12px 16px', background: '#fff', borderRadius: 12, padding: 16, boxShadow: '0 1px 3px rgba(0,0,0,0.06)' }}>
          <div style={{ fontSize: 15, fontWeight: 600, marginBottom: 12, color: '#333' }}>
            收款信息（请转账至以下账户）
          </div>
          <div style={{ background: '#fffbe6', border: '1px solid #ffe58f', borderRadius: 8, padding: 10, marginBottom: 12, fontSize: 12, color: '#d48806' }}>
            请务必使用本人账户转账，备注不要填写任何与数字货币相关的信息
          </div>
          {order.payment_methods!.map((pm, idx) => (
            <div key={idx} style={{ background: '#fafafa', borderRadius: 8, padding: 12, marginBottom: idx < order.payment_methods!.length - 1 ? 8 : 0 }}>
              <div style={{ fontSize: 14, fontWeight: 600, color: '#1890ff', marginBottom: 8 }}>
                {PAY_TYPE_NAMES[pm.type] || pm.type}
              </div>
              <div style={{ fontSize: 13, lineHeight: 2, color: '#333' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <span><span style={{ color: '#999' }}>户名：</span><strong>{pm.account_name}</strong></span>
                  <button onClick={() => copyText(pm.account_name)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <span><span style={{ color: '#999' }}>账号：</span><strong>{pm.account_no}</strong></span>
                  <button onClick={() => copyText(pm.account_no)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
                </div>
                {pm.bank_name && (
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                    <span><span style={{ color: '#999' }}>开户行：</span>{pm.bank_name}</span>
                    <button onClick={() => copyText(pm.bank_name)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
                  </div>
                )}
              </div>
              {pm.qr_code && (
                <div style={{ marginTop: 8, textAlign: 'center' }}>
                  <img src={pm.qr_code} alt="收款码" style={{ maxWidth: 160, borderRadius: 8, border: '1px solid #f0f0f0' }} />
                </div>
              )}
            </div>
          ))}
        </div>
      )}

      {/* Sell order: show seller (member) payment info */}
      {showSellerInfo && (
        <div style={{ margin: '12px 16px', background: '#fff', borderRadius: 12, padding: 16, boxShadow: '0 1px 3px rgba(0,0,0,0.06)' }}>
          <div style={{ fontSize: 15, fontWeight: 600, marginBottom: 12, color: '#333' }}>
            您的收款信息（承兑商将付款至此账户）
          </div>
          <div style={{ background: '#f6ffed', border: '1px solid #b7eb8f', borderRadius: 8, padding: 10, marginBottom: 12, fontSize: 12, color: '#389e0d' }}>
            请确认以下收款信息正确，承兑商将向此账户转账 ¥{order.cny_amount}
          </div>
          <div style={{ background: '#fafafa', borderRadius: 8, padding: 12 }}>
            <div style={{ fontSize: 14, fontWeight: 600, color: '#52c41a', marginBottom: 8 }}>
              {PAY_TYPE_NAMES[order.pay_type] || order.pay_type}
            </div>
            <div style={{ fontSize: 13, lineHeight: 2, color: '#333' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <span><span style={{ color: '#999' }}>收款人：</span><strong>{order.seller_info!.name}</strong></span>
                <button onClick={() => copyText(order.seller_info!.name)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
              </div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <span><span style={{ color: '#999' }}>收款账号：</span><strong>{order.seller_info!.account}</strong></span>
                <button onClick={() => copyText(order.seller_info!.account)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
              </div>
              {order.seller_info!.bank && (
                <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <span><span style={{ color: '#999' }}>开户行：</span>{order.seller_info!.bank}</span>
                  <button onClick={() => copyText(order.seller_info!.bank!)} style={{ fontSize: 11, color: '#1890ff', background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 4, padding: '1px 8px', cursor: 'pointer' }}>复制</button>
                </div>
              )}
            </div>
            {order.seller_info!.qr_code && (
              <div style={{ marginTop: 8, textAlign: 'center' }}>
                <img src={order.seller_info!.qr_code} alt="收款码" style={{ maxWidth: 160, borderRadius: 8, border: '1px solid #f0f0f0' }} />
              </div>
            )}
          </div>
        </div>
      )}

      {/* Upload Proof & Confirm */}
      {canPay && !confirmDone && (
        <div style={{ margin: '12px 16px', background: '#fff', borderRadius: 12, padding: 16, boxShadow: '0 1px 3px rgba(0,0,0,0.06)' }}>
          <div style={{ fontSize: 15, fontWeight: 600, marginBottom: 4, color: '#333' }}>上传付款凭证<span style={{ fontSize: 12, fontWeight: 400, color: '#999' }}>（选填）</span></div>
          <div style={{ fontSize: 12, color: '#999', marginBottom: 12 }}>网络不佳时可跳过，直接点击确认付款</div>
          {proofUrl ? (
            <div style={{ textAlign: 'center', marginBottom: 12 }}>
              <img src={proofUrl} alt="付款凭证" style={{ maxWidth: 200, maxHeight: 200, borderRadius: 8, border: '1px solid #f0f0f0' }} />
              <div style={{ marginTop: 6 }}>
                <button
                  onClick={() => setProofUrl('')}
                  style={{ fontSize: 12, color: '#ff4d4f', background: 'none', border: 'none', cursor: 'pointer', textDecoration: 'underline' }}
                >
                  重新上传
                </button>
              </div>
            </div>
          ) : (
            <label style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', width: '100%', height: 120, border: '2px dashed #d9d9d9', borderRadius: 8, cursor: 'pointer', background: '#fafafa' }}>
              <input type="file" accept="image/*" style={{ display: 'none' }} onChange={handleUploadProof} disabled={uploadingProof} />
              {uploadingProof ? (
                <span style={{ color: '#999' }}>上传中...</span>
              ) : (
                <>
                  <span style={{ fontSize: 28, color: '#bbb' }}>📷</span>
                  <span style={{ fontSize: 13, color: '#999', marginTop: 4 }}>点击上传转账截图</span>
                </>
              )}
            </label>
          )}
          <button
            onClick={handleConfirmPaid}
            disabled={confirming}
            style={{
              width: '100%', padding: 14, border: 'none', borderRadius: 8, fontSize: 16, fontWeight: 600,
              background: confirming ? '#d9d9d9' : '#1890ff', color: '#fff', cursor: confirming ? 'not-allowed' : 'pointer',
              marginTop: 8,
            }}
          >
            {confirming ? '确认中...' : '我已转账，确认付款'}
          </button>
        </div>
      )}

      {/* Confirmed message */}
      {(confirmDone || order.status === 2) && order.status !== 3 && (
        <div style={{ margin: '12px 16px', background: '#f6ffed', border: '1px solid #b7eb8f', borderRadius: 12, padding: 16, textAlign: 'center' }}>
          <div style={{ fontSize: 32, marginBottom: 8 }}>✅</div>
          <div style={{ fontSize: 15, fontWeight: 600, color: '#52c41a' }}>付款确认成功</div>
          <div style={{ fontSize: 13, color: '#999', marginTop: 4 }}>请耐心等待承兑商核实并放币，页面会自动刷新</div>
        </div>
      )}

      {/* Completed */}
      {order.status === 3 && (
        <div style={{ margin: '12px 16px', background: '#f6ffed', border: '1px solid #b7eb8f', borderRadius: 12, padding: 24, textAlign: 'center' }}>
          <div style={{ fontSize: 48, marginBottom: 8 }}>🎉</div>
          <div style={{ fontSize: 18, fontWeight: 700, color: '#389e0d' }}>交易完成</div>
          <div style={{ fontSize: 14, color: '#999', marginTop: 8 }}>
            {isBuy ? `${order.usdt_amount} USDT 已成功到账` : `¥${order.cny_amount} 已付款完成`}
          </div>
          {order.completed_at && (
            <div style={{ fontSize: 12, color: '#bbb', marginTop: 4 }}>
              完成时间: {new Date(order.completed_at).toLocaleString('zh-CN')}
            </div>
          )}
        </div>
      )}

      {/* Cancelled */}
      {order.status === 4 && (
        <div style={{ margin: '12px 16px', background: '#fff2f0', border: '1px solid #ffccc7', borderRadius: 12, padding: 24, textAlign: 'center' }}>
          <div style={{ fontSize: 48, marginBottom: 8 }}>❌</div>
          <div style={{ fontSize: 18, fontWeight: 700, color: '#ff4d4f' }}>订单已取消</div>
          <div style={{ fontSize: 13, color: '#999', marginTop: 8 }}>如有疑问请联系客服</div>
        </div>
      )}

      {/* Footer */}
      <div style={{ padding: '24px 16px', textAlign: 'center' }}>
        <div style={{ fontSize: 12, color: '#bbb' }}>安全交易由平台担保 · 资金安全有保障</div>
      </div>
    </div>
  );
}
