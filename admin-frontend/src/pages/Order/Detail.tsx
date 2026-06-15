import { useParams } from 'react-router-dom';
import { Card, Descriptions, Tag, Button, Space, Modal, Input, message, Divider, Image, Row, Col } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getOrderDetail, forceRelease, forceCancel } from '@/api/order';
import dayjs from 'dayjs';
import { useState } from 'react';
import OrderChat from '@/components/OrderChat';

const statusMap: Record<number, { text: string; color: string }> = {
  0: { text: '待匹配', color: 'default' },
  1: { text: '已锁定', color: 'processing' },
  2: { text: '已付款', color: 'warning' },
  3: { text: '已完成', color: 'success' },
  4: { text: '已取消', color: 'error' },
  5: { text: '仲裁中', color: 'purple' },
};

const payTypeMap: Record<string, string> = {
  alipay: '支付宝',
  wechat: '微信',
  bank: '银行卡',
};

export default function OrderDetail() {
  const { id } = useParams<{ id: string }>();
  const queryClient = useQueryClient();
  const [releaseModalOpen, setReleaseModalOpen] = useState(false);
  const [cancelModalOpen, setCancelModalOpen] = useState(false);
  const [reason, setReason] = useState('');

  if (!id || isNaN(Number(id))) {
    return (
      <div style={{ padding: 24, textAlign: 'center' }}>
        <h2>订单ID无效</h2>
        <p>请从订单列表中选择一个订单查看详情</p>
      </div>
    );
  }

  const { data, isLoading } = useQuery({
    queryKey: ['order-detail', id],
    queryFn: () => getOrderDetail(Number(id)),
  });

  const releaseMutation = useMutation({
    mutationFn: (reason: string) => forceRelease(Number(id), reason),
    onSuccess: () => {
      message.success('订单已强制释放');
      queryClient.invalidateQueries({ queryKey: ['order-detail', id] });
      setReleaseModalOpen(false);
      setReason('');
    },
  });

  const cancelMutation = useMutation({
    mutationFn: (reason: string) => forceCancel(Number(id), reason),
    onSuccess: () => {
      message.success('订单已强制取消');
      queryClient.invalidateQueries({ queryKey: ['order-detail', id] });
      setCancelModalOpen(false);
      setReason('');
    },
  });

  if (isLoading) return <div>加载中...</div>;

  const order = data?.data;
  if (!order) return <div>订单不存在</div>;

  const isForex = order.source === 'forex';
  const st = statusMap[order.status] || { text: '未知', color: 'default' };
  const memberPayInfo = order.member_pay_info || {};
  const sellerInfo = order.seller_info || {};
  const profitLog = order.profit_log;
  const proofs = order.proofs || [];

  return (
    <div style={{ display: 'grid', gridTemplateColumns: '1.1fr 0.9fr', gap: 16 }}>
      <div>
        <h1 style={{ marginBottom: 16 }}>订单详情</h1>

        {/* 基本信息 */}
        <Card
          title="基本信息"
          size="small"
          extra={
            (order.status === 1 || order.status === 2) && (
              <Space>
                <Button type="primary" size="small" onClick={() => setReleaseModalOpen(true)}>强制释放</Button>
                <Button danger size="small" onClick={() => setCancelModalOpen(true)}>强制取消</Button>
              </Space>
            )
          }
        >
          <Descriptions column={2} bordered size="small">
            <Descriptions.Item label="订单号">{order.order_no}</Descriptions.Item>
            <Descriptions.Item label="状态"><Tag color={st.color}>{st.text}</Tag></Descriptions.Item>
            <Descriptions.Item label="来源">
              <Tag color={isForex ? 'purple' : 'cyan'}>{isForex ? '外汇平台' : 'C2C'}</Tag>
            </Descriptions.Item>
            <Descriptions.Item label="收款方式">
              {order.pay_type ? <Tag>{payTypeMap[order.pay_type] || order.pay_type}</Tag> : '-'}
            </Descriptions.Item>
            <Descriptions.Item label="承兑商">
              <div>
                <div>{order.merchant?.user?.username || '-'} ({order.merchant?.user?.phone || ''})</div>
                <Tag color={order.order_type === 1 ? 'green' : 'blue'} style={{ marginTop: 4 }}>
                  {order.order_type === 1 ? '卖出 USDT' : '买入 USDT'}
                </Tag>
              </div>
            </Descriptions.Item>
            <Descriptions.Item label={isForex ? '外汇平台客户' : '会员'}>
              <div>
                {isForex ? (
                  <div>{order.forex_platform?.name || '外汇平台'}</div>
                ) : (
                  <div>{order.member?.username || '-'} ({order.member?.phone || ''})</div>
                )}
                <Tag color={order.order_type === 1 ? 'blue' : 'green'} style={{ marginTop: 4 }}>
                  {order.order_type === 1 ? '买入 USDT' : '卖出 USDT'}
                </Tag>
              </div>
            </Descriptions.Item>
            <Descriptions.Item label="USDT金额（外汇视角）">
              <span style={{ fontWeight: 600 }}>{Number(order.usdt_amount).toFixed(4)} U</span>
            </Descriptions.Item>
            <Descriptions.Item label="CNY金额">
              <span style={{ fontWeight: 600, color: '#cf1322' }}>¥{Number(order.cny_amount).toFixed(2)}</span>
            </Descriptions.Item>
            <Descriptions.Item label="系统汇率（外汇）">¥{Number(order.price).toFixed(4)}</Descriptions.Item>
            {isForex && order.listing_price && (
              <>
                <Descriptions.Item label="挂单汇率（承兑商）">
                  <span style={{ color: '#1890ff', fontWeight: 600 }}>¥{Number(order.listing_price).toFixed(4)}</span>
                </Descriptions.Item>
                <Descriptions.Item label="USDT数量（承兑商视角）">
                  <span style={{ color: '#1890ff', fontWeight: 600 }}>{Number(order.merchant_usdt_amount).toFixed(4)} U</span>
                </Descriptions.Item>
                <Descriptions.Item label="汇率差额（利润来源）">
                  <span style={{ color: '#cf1322', fontWeight: 600 }}>
                    {(Number(order.usdt_amount) - Number(order.merchant_usdt_amount)).toFixed(4)} U
                  </span>
                </Descriptions.Item>
              </>
            )}
            <Descriptions.Item label="手续费">
              {order.fee && Number(order.fee) > 0 ? `${Number(order.fee).toFixed(4)} U` : '0'}
            </Descriptions.Item>
            {isForex && (
              <>
                <Descriptions.Item label="外部订单号">
                  <span style={{ fontFamily: 'monospace' }}>{order.forex_order_id || '-'}</span>
                </Descriptions.Item>
                <Descriptions.Item label="回调状态">
                  {order.callback_status === 'success' && <Tag color="green">成功</Tag>}
                  {order.callback_status === 'failed' && <Tag color="red">失败</Tag>}
                  {order.callback_status === 'pending' && <Tag color="orange">待回调</Tag>}
                </Descriptions.Item>
                <Descriptions.Item label="外汇平台">{order.forex_platform?.name || order.forex_platform_id || '-'}</Descriptions.Item>
                <Descriptions.Item label="外汇钱包">{order.forex_wallet || '-'}</Descriptions.Item>
              </>
            )}
            <Descriptions.Item label="链上哈希" span={2}>
              {order.chain_tx_hash ? (
                <a href={`https://tronscan.org/#/transaction/${order.chain_tx_hash}`} target="_blank" rel="noreferrer" style={{ fontFamily: 'monospace', fontSize: 12 }}>
                  {order.chain_tx_hash}
                </a>
              ) : '-'}
            </Descriptions.Item>
          </Descriptions>
        </Card>

        {/* 时间线 */}
        <Card title="时间信息" size="small" style={{ marginTop: 12 }}>
          <Descriptions column={2} bordered size="small">
            <Descriptions.Item label="创建时间">{order.created_at ? dayjs(order.created_at).format('YYYY-MM-DD HH:mm:ss') : '-'}</Descriptions.Item>
            <Descriptions.Item label="锁定时间">{order.locked_at ? dayjs(order.locked_at).format('YYYY-MM-DD HH:mm:ss') : '-'}</Descriptions.Item>
            <Descriptions.Item label="付款时间">{order.paid_at ? dayjs(order.paid_at).format('YYYY-MM-DD HH:mm:ss') : '-'}</Descriptions.Item>
            <Descriptions.Item label="完成时间">
              {order.completed_at ? (
                <span style={{ color: '#3f8600', fontWeight: 600 }}>{dayjs(order.completed_at).format('YYYY-MM-DD HH:mm:ss')}</span>
              ) : '-'}
            </Descriptions.Item>
            {order.cancelled_at && (
              <Descriptions.Item label="取消时间" span={2}>
                <span style={{ color: '#cf1322' }}>{dayjs(order.cancelled_at).format('YYYY-MM-DD HH:mm:ss')}</span>
              </Descriptions.Item>
            )}
            <Descriptions.Item label="超时时间">{order.timeout_at ? dayjs(order.timeout_at).format('YYYY-MM-DD HH:mm:ss') : '-'}</Descriptions.Item>
            <Descriptions.Item label="更新时间">{order.updated_at ? dayjs(order.updated_at).format('YYYY-MM-DD HH:mm:ss') : '-'}</Descriptions.Item>
          </Descriptions>
        </Card>

        {/* 交易方实名信息 */}
        {(order.payer_real_name || order.receiver_real_name) && (
          <Card title="交易方信息" size="small" style={{ marginTop: 12 }}>
            <Descriptions column={2} bordered size="small">
              <Descriptions.Item label="付款人">
                <span style={{ fontWeight: 600, color: '#cf1322', fontSize: 15 }}>
                  {order.payer_real_name || '-'}
                </span>
              </Descriptions.Item>
              <Descriptions.Item label="收款人">
                <span style={{ fontWeight: 600, color: '#1890ff', fontSize: 15 }}>
                  {order.receiver_real_name || '-'}
                </span>
              </Descriptions.Item>
            </Descriptions>
          </Card>
        )}

        {/* 收付款信息 */}
        <Card title="收付款信息" size="small" style={{ marginTop: 12 }}>
          <Row gutter={16}>
            {order.order_type === 1 ? (
              <>
                {/* 买U：承兑商收款，会员/外汇付款 */}
                <Col span={12}>
                  <h4 style={{ marginBottom: 8, color: '#1890ff' }}>收款方（承兑商）</h4>
                  <Descriptions column={1} bordered size="small">
                    <Descriptions.Item label="姓名">{sellerInfo.name || '-'}</Descriptions.Item>
                    <Descriptions.Item label="账号">{sellerInfo.account || '-'}</Descriptions.Item>
                    <Descriptions.Item label="银行">{sellerInfo.bank || '-'}</Descriptions.Item>
                    {sellerInfo.qr_code && (
                      <Descriptions.Item label="收款码">
                        <Image src={sellerInfo.qr_code} width={120} style={{ border: '1px solid #d9d9d9', borderRadius: 4 }} />
                      </Descriptions.Item>
                    )}
                  </Descriptions>
                </Col>
                <Col span={12}>
                  <h4 style={{ marginBottom: 8, color: '#cf1322' }}>付款方（{isForex ? '外汇平台客户' : '会员'}）</h4>
                  <Descriptions column={1} bordered size="small">
                    <Descriptions.Item label="付款人">{memberPayInfo.payer_name || memberPayInfo.name || '-'}</Descriptions.Item>
                    <Descriptions.Item label="付款账号">{memberPayInfo.payer_account || memberPayInfo.account || '-'}</Descriptions.Item>
                    {memberPayInfo.confirmed_at && (
                      <Descriptions.Item label="确认时间">{dayjs(memberPayInfo.confirmed_at).format('YYYY-MM-DD HH:mm:ss')}</Descriptions.Item>
                    )}
                  </Descriptions>
                </Col>
              </>
            ) : (
              <>
                {/* 卖U：承兑商付款，会员/外汇收款 */}
                <Col span={12}>
                  <h4 style={{ marginBottom: 8, color: '#cf1322' }}>付款方（承兑商）</h4>
                  <Descriptions column={1} bordered size="small">
                    <Descriptions.Item label="姓名">{order.merchant?.real_name || order.merchant?.user?.username || '-'}</Descriptions.Item>
                    <Descriptions.Item label="付款信息">
                      {memberPayInfo.payer_name || memberPayInfo.name || '-'}
                      {(memberPayInfo.payer_account || memberPayInfo.account) && (
                        <span style={{ marginLeft: 8 }}>{memberPayInfo.payer_account || memberPayInfo.account}</span>
                      )}
                    </Descriptions.Item>
                    {memberPayInfo.confirmed_at && (
                      <Descriptions.Item label="付款时间">{dayjs(memberPayInfo.confirmed_at).format('YYYY-MM-DD HH:mm:ss')}</Descriptions.Item>
                    )}
                  </Descriptions>
                </Col>
                <Col span={12}>
                  <h4 style={{ marginBottom: 8, color: '#1890ff' }}>收款方（{isForex ? '外汇平台客户' : '会员'}）</h4>
                  <Descriptions column={1} bordered size="small">
                    <Descriptions.Item label="姓名">{sellerInfo.name || '-'}</Descriptions.Item>
                    <Descriptions.Item label="账号">{sellerInfo.account || '-'}</Descriptions.Item>
                    <Descriptions.Item label="银行">{sellerInfo.bank || '-'}</Descriptions.Item>
                    {sellerInfo.qr_code && (
                      <Descriptions.Item label="收款码">
                        <Image src={sellerInfo.qr_code} width={120} style={{ border: '1px solid #d9d9d9', borderRadius: 4 }} />
                      </Descriptions.Item>
                    )}
                  </Descriptions>
                </Col>
              </>
            )}
          </Row>
        </Card>

        {/* 支付凭证 */}
        {(proofs.length > 0 || memberPayInfo.payment_proof || order.payment_proof) && (
          <Card title="支付凭证" size="small" style={{ marginTop: 12 }}>
            <Space wrap size={12}>
              {order.payment_proof && (
                <Image src={order.payment_proof} width={200} style={{ border: '1px solid #d9d9d9', borderRadius: 4 }} />
              )}
              {memberPayInfo.payment_proof && memberPayInfo.payment_proof !== order.payment_proof && (
                <Image src={memberPayInfo.payment_proof} width={200} style={{ border: '1px solid #d9d9d9', borderRadius: 4 }} />
              )}
              {proofs.map((p: any) => (
                <div key={p.id}>
                  {p.image_url && <Image src={p.image_url} width={200} style={{ border: '1px solid #d9d9d9', borderRadius: 4 }} />}
                  {p.remark && <div style={{ fontSize: 12, color: '#999', marginTop: 4 }}>{p.remark}</div>}
                  <div style={{ fontSize: 11, color: '#bbb' }}>{p.created_at ? dayjs(p.created_at).format('MM-DD HH:mm') : ''}</div>
                </div>
              ))}
            </Space>
            {proofs.length === 0 && !memberPayInfo.payment_proof && !order.payment_proof && <span style={{ color: '#999' }}>暂无凭证</span>}
          </Card>
        )}

        {/* 利润分配 */}
        {profitLog && (
          <Card title="利润分配" size="small" style={{ marginTop: 12 }}>
            <Descriptions column={2} bordered size="small">
              <Descriptions.Item label="总利润">
                <span style={{ fontWeight: 600, color: '#cf1322' }}>{Number(profitLog.total_profit).toFixed(4)} U</span>
              </Descriptions.Item>
              <Descriptions.Item label="承兑商">
                {Number(profitLog.merchant_profit).toFixed(4)} U ({profitLog.merchant_rate}%)
              </Descriptions.Item>
              <Descriptions.Item label="总代理">
                {profitLog.general_agent_profit && Number(profitLog.general_agent_profit) > 0
                  ? `${Number(profitLog.general_agent_profit).toFixed(4)} U (${profitLog.general_agent_rate}%)`
                  : '-'}
                {profitLog.general_agent_to && <div style={{ fontSize: 11, color: '#999' }}>{profitLog.general_agent_to}</div>}
              </Descriptions.Item>
              <Descriptions.Item label="上级代理">
                {profitLog.agent_profit && Number(profitLog.agent_profit) > 0
                  ? `${Number(profitLog.agent_profit).toFixed(4)} U (${profitLog.agent_rate}%)`
                  : '-'}
                {profitLog.agent_to && <div style={{ fontSize: 11, color: '#999' }}>{profitLog.agent_to}</div>}
              </Descriptions.Item>
              <Descriptions.Item label="平台利润" span={2}>
                <span style={{ fontWeight: 600, color: '#3f8600' }}>{Number(profitLog.platform_profit).toFixed(4)} U</span>
                <span style={{ color: '#999', marginLeft: 8 }}>({profitLog.platform_rate}%)</span>
              </Descriptions.Item>
            </Descriptions>
          </Card>
        )}
      </div>

      {/* 右侧 */}
      <div>
        {!isForex ? (
          <>
            <h2 style={{ marginBottom: 12 }}>订单聊天</h2>
            <Card><OrderChat orderId={Number(id)} /></Card>
          </>
        ) : (
          <>
            <h2 style={{ marginBottom: 12 }}>外汇平台订单</h2>
            <Card>
              <p style={{ color: '#888' }}>此订单来自外汇平台API，无聊天记录。</p>
              <Descriptions column={1} bordered size="small" style={{ marginTop: 12 }}>
                <Descriptions.Item label="外部订单号">{order.forex_order_id || '-'}</Descriptions.Item>
                <Descriptions.Item label="外汇平台">{order.forex_platform?.name || '-'}</Descriptions.Item>
                <Descriptions.Item label="外汇钱包">{order.forex_wallet || '-'}</Descriptions.Item>
                <Descriptions.Item label="池类型">{order.pool_type === 1 ? '商户池' : order.pool_type === 2 ? '外汇池' : '-'}</Descriptions.Item>
                <Descriptions.Item label="回调状态">
                  {order.callback_status === 'success' && <Tag color="green">已回调成功</Tag>}
                  {order.callback_status === 'failed' && <Tag color="red">回调失败</Tag>}
                  {order.callback_status === 'pending' && <Tag color="orange">待回调</Tag>}
                </Descriptions.Item>
              </Descriptions>
            </Card>
          </>
        )}

        {/* 管理操作 */}
        {(order.status === 1 || order.status === 2) && (
          <Card title="管理操作" size="small" style={{ marginTop: 12 }}>
            <Space>
              <Button type="primary" onClick={() => setReleaseModalOpen(true)}>强制释放</Button>
              <Button danger onClick={() => setCancelModalOpen(true)}>强制取消</Button>
            </Space>
          </Card>
        )}

        {order.admin_note && (
          <Card title="管理员备注" size="small" style={{ marginTop: 12 }}>
            <p>{order.admin_note}</p>
          </Card>
        )}
      </div>

      <Modal
        title="强制释放订单"
        open={releaseModalOpen}
        onOk={() => releaseMutation.mutate(reason)}
        onCancel={() => { setReleaseModalOpen(false); setReason(''); }}
        confirmLoading={releaseMutation.isPending}
      >
        <p>确定要强制释放此订单吗？</p>
        <Input.TextArea placeholder="请输入操作原因" value={reason} onChange={e => setReason(e.target.value)} rows={4} />
      </Modal>

      <Modal
        title="强制取消订单"
        open={cancelModalOpen}
        onOk={() => cancelMutation.mutate(reason)}
        onCancel={() => { setCancelModalOpen(false); setReason(''); }}
        confirmLoading={cancelMutation.isPending}
      >
        <p>确定要强制取消此订单吗？</p>
        <Input.TextArea placeholder="请输入操作原因" value={reason} onChange={e => setReason(e.target.value)} rows={4} />
      </Modal>
    </div>
  );
}
