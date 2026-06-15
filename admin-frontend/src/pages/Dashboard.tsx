import { useState } from 'react';
import { Card, Row, Col, Statistic, Badge, Segmented, Spin, Divider } from 'antd';
import { BellOutlined, TeamOutlined, UserOutlined, SwapOutlined, GlobalOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import { getOverviewStats } from '@/api/stats';
import { useNavigate } from 'react-router-dom';

export default function Dashboard() {
  const navigate = useNavigate();
  const [timeRange, setTimeRange] = useState<'7d' | '30d' | 'all'>('7d');

  const { data, isLoading } = useQuery({
    queryKey: ['overview-stats', timeRange],
    queryFn: () => getOverviewStats({ time_range: timeRange }),
    refetchInterval: 30000,
  });

  const stats = data?.data;

  const OrderCard = ({ title, icon, sellData, buyData, color }: {
    title: string;
    icon: React.ReactNode;
    sellData: any;
    buyData: any;
    color: string;
  }) => (
    <Card
      title={<span>{icon} {title}</span>}
      size="small"
      headStyle={{ background: color, color: '#fff', fontSize: 14 }}
    >
      <Row gutter={16}>
        <Col span={12}>
          <Statistic
            title="今日卖U金额"
            value={sellData?.amount || 0}
            precision={2}
            suffix="CNY"
            valueStyle={{ fontSize: 18, color: '#1890ff' }}
          />
          <div style={{ fontSize: 12, color: '#999', marginTop: 4 }}>
            {sellData?.success_count || 0}/{sellData?.count || 0}笔 成功率 {sellData?.success_rate || 0}%
          </div>
        </Col>
        <Col span={12}>
          <Statistic
            title="今日买U金额"
            value={buyData?.amount || 0}
            precision={2}
            suffix="CNY"
            valueStyle={{ fontSize: 18, color: '#cf1322' }}
          />
          <div style={{ fontSize: 12, color: '#999', marginTop: 4 }}>
            {buyData?.success_count || 0}/{buyData?.count || 0}笔 成功率 {buyData?.success_rate || 0}%
          </div>
        </Col>
      </Row>
    </Card>
  );

  const CumulativeCard = ({ title, icon, data: cumData, color }: {
    title: string;
    icon: React.ReactNode;
    data: any;
    color: string;
  }) => (
    <Card size="small" title={<span>{icon} {title}</span>} headStyle={{ background: color, color: '#fff', fontSize: 14 }}>
      <Row gutter={16}>
        <Col span={12}>
          <Statistic title="卖U总额" value={cumData?.sell_amount || 0} precision={2} suffix="CNY" valueStyle={{ fontSize: 18, color: '#1890ff' }} />
          <div style={{ fontSize: 12, color: '#999' }}>{cumData?.sell_count || 0} 笔</div>
        </Col>
        <Col span={12}>
          <Statistic title="买U总额" value={cumData?.buy_amount || 0} precision={2} suffix="CNY" valueStyle={{ fontSize: 18, color: '#cf1322' }} />
          <div style={{ fontSize: 12, color: '#999' }}>{cumData?.buy_count || 0} 笔</div>
        </Col>
      </Row>
    </Card>
  );

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>控制台</h1>

      <Spin spinning={isLoading}>
        {/* 在线人数 + 系统通知 */}
        <Row gutter={[16, 16]}>
          <Col xs={24} sm={8} lg={6}>
            <Card>
              <Statistic
                title={<span><TeamOutlined /> 承兑商在线</span>}
                value={stats?.merchants_online?.current || 0}
                suffix={<span style={{ fontSize: 14, color: '#999' }}>/ {stats?.merchants_online?.total || 0} 人</span>}
                valueStyle={{ color: '#3f8600' }}
              />
            </Card>
          </Col>
          <Col xs={24} sm={8} lg={6}>
            <Card>
              <Statistic
                title={<span><UserOutlined /> 用户在线</span>}
                value={stats?.users_online?.current || 0}
                suffix={<span style={{ fontSize: 14, color: '#999' }}>/ {stats?.users_online?.total || 0} 人</span>}
                valueStyle={{ color: '#1890ff' }}
              />
            </Card>
          </Col>
          <Col xs={24} sm={8} lg={12}>
            <Card>
              <div style={{ display: 'flex', alignItems: 'center', marginBottom: 8 }}>
                <BellOutlined style={{ fontSize: 20, marginRight: 8 }} />
                <span style={{ fontSize: 14, color: 'rgba(0, 0, 0, 0.45)' }}>系统通知</span>
              </div>
              <div style={{ display: 'flex', gap: 32, marginTop: 8 }}>
                <div style={{ cursor: 'pointer' }} onClick={() => navigate('/arbitration')}>
                  <Badge count={stats?.system_notifications?.pending_disputes || 0} showZero>
                    <div>
                      <div style={{ fontSize: 24, fontWeight: 600 }}>{stats?.system_notifications?.pending_disputes || 0}</div>
                      <div style={{ fontSize: 12, color: '#999' }}>待处理申诉</div>
                    </div>
                  </Badge>
                </div>
                <div style={{ cursor: 'pointer' }} onClick={() => navigate('/proof/review')}>
                  <Badge count={stats?.system_notifications?.pending_proofs || 0} showZero>
                    <div>
                      <div style={{ fontSize: 24, fontWeight: 600 }}>{stats?.system_notifications?.pending_proofs || 0}</div>
                      <div style={{ fontSize: 12, color: '#999' }}>待审核凭证</div>
                    </div>
                  </Badge>
                </div>
              </div>
            </Card>
          </Col>
        </Row>

        {/* 今日订单 - C2C vs 外汇 */}
        <Divider orientation="left" style={{ marginTop: 24, marginBottom: 16 }}>今日订单</Divider>
        <Row gutter={[16, 16]}>
          <Col xs={24} lg={12}>
            <OrderCard
              title="C2C 交易"
              icon={<SwapOutlined />}
              sellData={stats?.c2c?.today_sell_orders}
              buyData={stats?.c2c?.today_buy_orders}
              color="#1890ff"
            />
          </Col>
          <Col xs={24} lg={12}>
            <OrderCard
              title="外汇平台"
              icon={<GlobalOutlined />}
              sellData={stats?.forex?.today_sell_orders}
              buyData={stats?.forex?.today_buy_orders}
              color="#722ed1"
            />
          </Col>
        </Row>

        {/* 累计总额 - C2C vs 外汇 */}
        <Divider orientation="left" style={{ marginTop: 24, marginBottom: 16 }}>
          累计总额
          <Segmented
            style={{ marginLeft: 16 }}
            options={[
              { label: '近7天', value: '7d' },
              { label: '近30天', value: '30d' },
              { label: '全部', value: 'all' },
            ]}
            value={timeRange}
            onChange={(value) => setTimeRange(value as '7d' | '30d' | 'all')}
          />
        </Divider>
        <Row gutter={[16, 16]}>
          <Col xs={24} lg={12}>
            <CumulativeCard title="C2C 交易" icon={<SwapOutlined />} data={stats?.c2c?.cumulative_total} color="#1890ff" />
          </Col>
          <Col xs={24} lg={12}>
            <CumulativeCard title="外汇平台" icon={<GlobalOutlined />} data={stats?.forex?.cumulative_total} color="#722ed1" />
          </Col>
        </Row>
      </Spin>
    </div>
  );
}
