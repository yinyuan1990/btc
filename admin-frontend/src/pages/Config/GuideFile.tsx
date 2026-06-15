import { useState } from 'react';
import { Card, Button, message, Upload, Spin, Descriptions, Tag, Space, Typography } from 'antd';
import { UploadOutlined, FileOutlined, DeleteOutlined, EyeOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getGuideFileConfig, updateGuideFileConfig, uploadFile } from '@/api/config';

const { Text, Link } = Typography;

export default function GuideFileConfig() {
  const queryClient = useQueryClient();
  const [uploading, setUploading] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ['guide-file-config'],
    queryFn: getGuideFileConfig,
  });

  const configValue = data?.data?.value || {};

  const updateMutation = useMutation({
    mutationFn: updateGuideFileConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['guide-file-config'] });
    },
    onError: () => {
      message.error('保存失败');
    },
  });

  const handleUpload = async (file: File) => {
    setUploading(true);
    try {
      const formData = new FormData();
      formData.append('file', file);
      const res = await uploadFile(formData);
      const fileInfo = res?.data || {};

      updateMutation.mutate({
        value: {
          url: fileInfo.url,
          name: fileInfo.name || file.name,
          size: fileInfo.size || file.size,
          extension: fileInfo.extension || file.name.split('.').pop(),
          uploaded_at: new Date().toISOString(),
        },
      });
    } catch (e: any) {
      message.error('上传失败: ' + (e?.response?.data?.message || e?.message || '请稍后重试'));
    } finally {
      setUploading(false);
    }
    return false;
  };

  const handleDelete = () => {
    updateMutation.mutate({ value: {} });
  };

  const formatSize = (bytes: number) => {
    if (!bytes) return '-';
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1024 / 1024).toFixed(1) + ' MB';
  };

  if (isLoading) {
    return (
      <div style={{ textAlign: 'center', padding: 50 }}>
        <Spin size="large" />
      </div>
    );
  }

  return (
    <div>
      <Card title="新手指南文件管理" style={{ marginBottom: 16 }}>
        <Text type="secondary" style={{ display: 'block', marginBottom: 16 }}>
          上传新手指南文件（支持 PPT、PDF、Word 等格式），用户在"我的"页面可查看。
        </Text>

        {configValue?.url ? (
          <Card
            size="small"
            style={{ marginBottom: 16, background: '#fafafa' }}
          >
            <Descriptions column={1} size="small">
              <Descriptions.Item label="文件名">
                <Space>
                  <FileOutlined />
                  <Text>{configValue.name || '未知文件'}</Text>
                  <Tag color="blue">{(configValue.extension || '').toUpperCase()}</Tag>
                </Space>
              </Descriptions.Item>
              <Descriptions.Item label="文件大小">
                {formatSize(configValue.size)}
              </Descriptions.Item>
              <Descriptions.Item label="上传时间">
                {configValue.uploaded_at ? new Date(configValue.uploaded_at).toLocaleString('zh-CN') : '-'}
              </Descriptions.Item>
              <Descriptions.Item label="文件链接">
                <Link href={configValue.url} target="_blank" ellipsis style={{ maxWidth: 400 }}>
                  {configValue.url}
                </Link>
              </Descriptions.Item>
            </Descriptions>
            <Space style={{ marginTop: 12 }}>
              <Button
                icon={<EyeOutlined />}
                onClick={() => window.open(configValue.url, '_blank')}
              >
                预览/下载
              </Button>
              <Button
                danger
                icon={<DeleteOutlined />}
                onClick={handleDelete}
                loading={updateMutation.isPending}
              >
                删除文件
              </Button>
            </Space>
          </Card>
        ) : (
          <div style={{ textAlign: 'center', padding: '30px 0', color: '#999', marginBottom: 16 }}>
            暂未上传新手指南文件
          </div>
        )}

        <Upload
          beforeUpload={handleUpload}
          showUploadList={false}
          accept=".ppt,.pptx,.pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif"
        >
          <Button
            type="primary"
            icon={<UploadOutlined />}
            loading={uploading}
            size="large"
          >
            {configValue?.url ? '替换文件' : '上传新手指南文件'}
          </Button>
        </Upload>
        <div style={{ marginTop: 8 }}>
          <Text type="secondary" style={{ fontSize: 12 }}>
            支持格式：PPT、PPTX、PDF、DOC、DOCX、图片等，最大 50MB
          </Text>
        </div>
      </Card>
    </div>
  );
}
