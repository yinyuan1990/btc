'use client';

import { useState } from 'react';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { BatteryWarning, Shield } from 'lucide-react';
import { useAndroidBatteryGuide, useSilentAudioKeepAlive } from '@/hooks/use-android-keepalive';

export function AndroidBatteryGuide() {
  useSilentAudioKeepAlive();
  const { showGuide, guideData, dismiss } = useAndroidBatteryGuide();
  const [dontShow, setDontShow] = useState(false);

  if (!showGuide || !guideData) return null;

  return (
    <Dialog open={showGuide} onOpenChange={(open) => !open && dismiss(dontShow)}>
      <DialogContent className="max-w-sm">
        <DialogHeader>
          <div className="flex items-center gap-2 mb-1">
            <BatteryWarning className="h-5 w-5 text-amber-500" />
            <DialogTitle>开启消息通知</DialogTitle>
          </div>
          <DialogDescription>
            检测到您的 {guideData.brand} 设备可能会限制后台运行，导致收不到订单通知。请按以下步骤设置：
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-2 my-2">
          {guideData.steps.map((step, i) => (
            <div key={i} className="flex gap-2 text-sm">
              <span className="flex-shrink-0 w-5 h-5 rounded-full bg-primary/10 text-primary text-xs flex items-center justify-center font-medium">
                {i + 1}
              </span>
              <span className="text-muted-foreground">{step}</span>
            </div>
          ))}
        </div>

        <div className="flex items-center gap-2 pt-1 border-t">
          <Shield className="h-4 w-4 text-muted-foreground flex-shrink-0" />
          <p className="text-xs text-muted-foreground">
            设置后可确保及时收到新订单、付款确认等重要通知
          </p>
        </div>

        <DialogFooter className="flex-col gap-2 sm:flex-col">
          <Button onClick={() => dismiss(dontShow)} className="w-full">
            我知道了
          </Button>
          <label className="flex items-center gap-2 text-xs text-muted-foreground cursor-pointer justify-center">
            <input
              type="checkbox"
              checked={dontShow}
              onChange={(e) => setDontShow(e.target.checked)}
              className="rounded"
            />
            7天内不再提醒
          </label>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
