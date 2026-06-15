import { useParams } from 'react-router-dom';
import { Card, Descriptions, Tag, Spin, Typography } from 'antd';
import { useQuery } from '@tanstack/react-query';
import { getLogDetail } from '@/api/log';

const { Paragraph } = Typography;

export default function LogDetail() {
  const { id } = useParams<{ id: string }>();

  const { data, isLoading } = useQuery({
    queryKey: ['log-detail', id],
    queryFn: () => getLogDetail(Number(id)),
    enabled: !!id,
  });

  if (isLoading) {
    return (
      <div style={{ textAlign: 'center', padding: 50 }}>
        <Spin size="large" />
      </div>
    );
  }

  const log = data?.data;

  const typeMap: Record<string, { text: string; color: string }> = {
    login: { text: '登录', color: 'blue' },
    logout: { text: '登出', color: 'default' },
    user_freeze: { text: '冻结用户', color: 'red' },
    user_unfreeze: { text: '解封用户', color: 'green' },
    kyc_approve: { text: 'KYC通过', color: 'success' },
    kyc_reject: { text: 'KYC拒绝', color: 'error' },
    merchant_approve: { text: '承兑商通过', color: 'success' },
    merchant_reject: { text: '承兑商拒绝', color: 'error' },
    arbitration: { text: '订单仲裁', color: 'orange' },
    config_update: { text: '配置修改', color: 'purple' },
    contract_lock: { text: 'USDT锁定', color: 'cyan' },
    contract_release: { text: 'USDT释放', color: 'cyan' },
  };

  const typeInfo = typeMap[log?.type] || { text: log?.type, color: 'default' };

  return (
    <div>
      <Card title="操作日志详情">
        <Descriptions column={2} bordered>
          <Descriptions.Item label="日志ID">{log?.id}</Descriptions.Item>
          <Descriptions.Item label="操作人">{log?.admin_name}</Descriptions.Item>
          <Descriptions.Item label="操作类型">
            <Tag color={typeInfo.color}>{typeInfo.text}</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="操作结果">
            <Tag color={log?.result === 'success' ? 'success' : 'error'}>
              {log?.result === 'success' ? '成功' : '失败'}
            </Tag>
          </Descriptions.Item>
          <Descriptions.Item label="IP地址">{log?.ip}</Descriptions.Item>
          <Descriptions.Item label="操作时间">{log?.created_at}</Descriptions.Item>
          <Descriptions.Item label="User Agent" span={2}>
            {log?.user_agent}
          </Descriptions.Item>
          <Descriptions.Item label="操作内容" span={2}>
            {log?.content}
          </Descriptions.Item>
        </Descriptions>

        {log?.before_data && (
          <Card type="inner" title="操作前数据" style={{ marginTop: 16 }}>
            <Paragraph>
              <pre style={{ background: '#f5f5f5', padding: 12, borderRadius: 4 }}>
                {JSON.stringify(log.before_data, null, 2)}
              </pre>
            </Paragraph>
          </Card>
        )}

        {log?.after_data && (
          <Card type="inner" title="操作后数据" style={{ marginTop: 16 }}>
            <Paragraph>
              <pre style={{ background: '#f5f5f5', padding: 12, borderRadius: 4 }}>
                {JSON.stringify(log.after_data, null, 2)}
              </pre>
            </Paragraph>
          </Card>
        )}

        {log?.error_message && (
          <Card type="inner" title="错误信息" style={{ marginTop: 16 }}>
            <Paragraph style={{ color: '#ff4d4f' }}>
              {log.error_message}
            </Paragraph>
          </Card>
        )}
      </Card>
    </div>
  );
}
